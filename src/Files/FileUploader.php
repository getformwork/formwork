<?php

namespace Formwork\Files;

use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Files\Events\FileAfterReplaceEvent;
use Formwork\Files\Events\FileAfterUploadEvent;
use Formwork\Files\Exceptions\InvalidFileNameException;
use Formwork\Files\Exceptions\InvalidSvgException;
use Formwork\Files\Exceptions\MimeTypeNotAllowedException;
use Formwork\Http\Exceptions\UploadedFileMoveException;
use Formwork\Http\Exceptions\UploadException;
use Formwork\Http\Exceptions\UploadFailedException;
use Formwork\Http\Files\UploadedFile;
use Formwork\Images\Image;
use Formwork\Sanitizer\SvgSanitizer;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\MimeType;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Validates uploaded files and moves them to their destination
 */
class FileUploader
{
    /**
     * @var array<string>
     */
    protected readonly array $allowedMimeTypes;

    /**
     * @var array<string>
     */
    protected readonly array $baseDestinations;

    public function __construct(
        protected readonly Config $config,
        protected readonly FileFactory $fileFactory,
        protected readonly ?EventDispatcher $events = null,
    ) {
        $this->allowedMimeTypes = Arr::map($this->config->getArray('system.files.allowedExtensions', []), fn(string $ext) => MimeType::fromExtension($ext));
        $this->baseDestinations = $this->config->getArray('system.files.uploads.baseDestinations', []);
    }

    /**
     * Get the allowed MIME types
     *
     * @return array<string>
     */
    public function allowedMimeTypes(): array
    {
        return $this->allowedMimeTypes;
    }

    /**
     * Upload a file to the destination and return the corresponding File instance
     *
     * @param ?array<string> $allowedMimeTypes
     * @param bool           $overwrite        Whether to overwrite the file if it already exists
     *
     * @throws UploadException If the file cannot be uploaded
     */
    public function upload(UploadedFile $uploadedFile, string $destinationPath, ?string $name = null, ?array $allowedMimeTypes = null, bool $overwrite = false): File
    {
        $mimeType = $this->validateUploadedFile($uploadedFile, $allowedMimeTypes ?? $this->allowedMimeTypes);

        $clientExtension = FileSystem::extension($uploadedFile->clientName());

        $extensions = MimeType::getAssociatedExtensions($mimeType);

        // Files with an extension which is not allowed would not be listed
        $allowedExtensions = Arr::map($this->config->getArray('system.files.allowedExtensions', []), fn(string $extension) => ltrim($extension, '.'));
        $extensions = array_values(array_intersect($extensions, $allowedExtensions)) ?: $extensions;

        $extension = in_array($clientExtension, $extensions, true) ? $clientExtension : $extensions[0];

        if (($slug = Str::slug($name ?? pathinfo($uploadedFile->clientName(), PATHINFO_FILENAME))) === '') {
            throw new InvalidFileNameException();
        }

        $file = $this->store($uploadedFile, $destinationPath, "{$slug}.{$extension}", $mimeType, $overwrite);

        $this->events?->dispatch(new FileAfterUploadEvent($file));

        return $file;
    }

    /**
     * Replace the given file with an uploaded one of the same MIME type, keeping its name
     *
     * @throws UploadException If the file cannot be uploaded
     *
     * @since 2.4.0
     */
    public function replace(UploadedFile $uploadedFile, File $file): File
    {
        $mimeType = $this->validateUploadedFile($uploadedFile, [$file->mimeType()]);

        $file = $this->store($uploadedFile, dirname($file->path()), basename($file->path()), $mimeType, overwrite: true);

        $this->events?->dispatch(new FileAfterReplaceEvent($file));

        return $file;
    }

    /**
     * Validate an uploaded file and return its MIME type
     *
     * @param array<string> $allowedMimeTypes
     *
     * @throws UploadFailedException       If the file was not uploaded
     * @throws MimeTypeNotAllowedException If the MIME type of the file is not allowed
     *
     * @since 2.4.0
     */
    protected function validateUploadedFile(UploadedFile $uploadedFile, array $allowedMimeTypes): string
    {
        if (!$uploadedFile->isUploaded()) {
            throw new UploadFailedException($uploadedFile);
        }

        // The temporary file has no extension
        $mimeType = MimeType::fromFile($uploadedFile->tempPath(), FileSystem::extension($uploadedFile->clientName()));

        if (!in_array($mimeType, $allowedMimeTypes, true)) {
            throw new MimeTypeNotAllowedException($mimeType);
        }

        return $mimeType;
    }

    /**
     * Move an uploaded file to the destination with the given filename and return the corresponding File instance
     *
     * @param bool $overwrite Whether to overwrite the file if it already exists
     *
     * @throws UploadedFileMoveException If the destination is not allowed
     * @throws UploadException           If the file cannot be sanitized or moved
     *
     * @since 2.4.0
     */
    protected function store(UploadedFile $uploadedFile, string $destinationPath, string $filename, string $mimeType, bool $overwrite): File
    {
        $resolvedPath = FileSystem::resolvePath($destinationPath);

        if (!array_any($this->baseDestinations, fn(string $basePath) => Path::isRelativeTo($resolvedPath, FileSystem::resolvePath($basePath)))) {
            throw new UploadedFileMoveException();
        }

        // Content files are written only when saving the pages
        if (
            str_ends_with($filename, $this->config->getString('system.pages.content.extension', '.md'))
            && Path::isRelativeTo($resolvedPath, FileSystem::resolvePath($this->config->getString('system.pages.path')))
        ) {
            throw new MimeTypeNotAllowedException($mimeType);
        }

        if (!FileSystem::isDirectory($resolvedPath, assertExists: false)) {
            FileSystem::createDirectory($resolvedPath, recursive: true);
        }

        // Sanitize SVG images before they are moved, so that unsafe data never reaches the destination
        if ($mimeType === 'image/svg+xml') {
            $this->sanitizeSvg($uploadedFile->tempPath());
        }

        $uploadedFile->move($destinationPath, $filename, $overwrite);

        $file = $this->fileFactory->make(FileSystem::joinPaths($destinationPath, $filename));

        // Process JPEG, PNG, WebP and AVIF images according to system options (e.g. quality)
        if (
            $file instanceof Image
            && in_array($file->mimeType(), ['image/jpeg', 'image/png', 'image/webp', 'image/avif'], true)
            && $this->config->getBool('system.files.uploads.processImages')
            && !$file->info()->isAnimation()
        ) {
            // The image is encoded again with the system options
            $file->saveAs($file->path());
        }

        return $file;
    }

    /**
     * Sanitize an SVG image in place
     *
     * @throws InvalidSvgException If the SVG image cannot be sanitized
     */
    protected function sanitizeSvg(string $path): void
    {
        try {
            $data = new SvgSanitizer()->sanitize(FileSystem::read($path));
        } catch (InvalidArgumentException|UnexpectedValueException $e) {
            throw new InvalidSvgException($e);
        }

        FileSystem::write($path, $data);
    }
}
