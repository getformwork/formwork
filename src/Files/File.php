<?php

namespace Formwork\Files;

use Formwork\Content\Model;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Files\Exceptions\FileUriGenerationException;
use Formwork\Parsers\Exceptions\ParseException;
use Formwork\Parsers\Yaml;
use Formwork\Schemes\Scheme;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\MimeType;
use RuntimeException;
use Stringable;

/**
 * Represents a file and provides its name, type, size and URI
 */
class File extends Model implements Arrayable, Stringable
{
    /**
     * Model identifier
     */
    protected const string MODEL_IDENTIFIER = 'file';

    /**
     * File name
     */
    protected readonly string $name;

    /**
     * File extension
     */
    protected readonly string $extension;

    /**
     * File MIME type
     */
    protected string $mimeType;

    /**
     * File type in a human-readable format
     *
     * @var 'archive'|'audio'|'document'|'image'|'pdf'|'presentation'|'spreadsheet'|'text'|'video'|null
     */
    protected ?string $type = null;

    /**
     * File size in a human-readable format
     */
    protected string $size;

    /**
     * File last modified time
     */
    protected int $lastModifiedTime;

    /**
     * File hash
     */
    protected string $hash;

    /**
     * File content hash
     */
    protected string $contentHash;

    /**
     * @param string $path File path
     */
    public function __construct(
        protected readonly string $path,
    ) {
        $this->name = basename($path);
        $this->extension = FileSystem::extension($path);
    }

    public function __toString(): string
    {
        return $this->name;
    }

    /**
     * Get the file path
     */
    #[Getter]
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Get the file name
     */
    #[Getter]
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Get the file extension
     */
    #[Getter]
    public function extension(): string
    {
        return $this->extension;
    }

    /**
     * Get the file MIME type
     */
    #[Getter]
    public function mimeType(): string
    {
        return $this->mimeType ??= FileSystem::mimeType($this->path);
    }

    /**
     * Get the file type in a human-readable format (`archive`, `audio`, `document`, `image`, `pdf`, `presentation`, `spreadsheet`, `text`, `video` or `null` if unknown)
     *
     * Image, audio and video types are restricted to the supported formats
     *
     * @return 'archive'|'audio'|'document'|'image'|'pdf'|'presentation'|'spreadsheet'|'text'|'video'|null
     */
    #[Getter]
    public function type(): ?string
    {
        if ($this->type !== null) {
            return $this->type;
        }
        if (str_starts_with($this->mimeType(), 'text')) {
            return $this->type = 'text';
        }
        if (str_starts_with($this->mimeType(), 'image') && $this->matchExtensions(['gif', 'jpg', 'jpeg', 'jpe', 'png', 'svg', 'webp'])) {
            return $this->type = 'image';
        }
        if (str_starts_with($this->mimeType(), 'audio') && $this->matchExtensions(['mp3', 'mpga', 'mp2', 'm2a', 'mp2a', 'm3a', 'm4a', 'mp4a', 'aac', 'wav', 'oga', 'ogg', 'spx', 'opus', 'flac'])) {
            return $this->type = 'audio';
        }
        if (str_starts_with($this->mimeType(), 'video') && $this->matchExtensions(['mp4', 'mpg4', 'mp4v', 'webm', 'ogg', 'mov'])) {
            return $this->type = 'video';
        }
        if ($this->matchExtensions(['pdf'])) {
            return $this->type = 'pdf';
        }
        if ($this->matchExtensions(['doc', 'docx', 'odt', 'odm', 'ott'])) {
            return $this->type = 'document';
        }
        if ($this->matchExtensions(['ppt', 'pptx', 'pps', 'odp', 'otp'])) {
            return $this->type = 'presentation';
        }
        if ($this->matchExtensions(['xls', 'xlsx', 'ods', 'ots'])) {
            return $this->type = 'spreadsheet';
        }
        if ($this->matchExtensions(['gz', '7z', 'bz2', 'rar', 'tar', 'zip'])) {
            return $this->type = 'archive';
        }
        return null;
    }

    /**
     * Get the file size in a human-readable format
     */
    #[Getter]
    public function size(): string
    {
        return $this->size ??= FileSystem::formatSize(FileSystem::fileSize($this->path));
    }

    /**
     * Get the file last modified time
     */
    #[Getter]
    public function lastModifiedTime(): int
    {
        return $this->lastModifiedTime ??= FileSystem::lastModifiedTime($this->path);
    }

    /**
     * Get the file hash
     */
    #[Getter(export: false)]
    public function hash(): string
    {
        return $this->hash ??= hash('sha256', "{$this->path}:{$this->lastModifiedTime()}");
    }

    /**
     * Get the file content hash
     *
     * @throws RuntimeException If file hash calculation fails
     */
    #[Getter(export: false)]
    public function contentHash(): string
    {
        if (isset($this->contentHash)) {
            return $this->contentHash;
        }
        if ($hash = hash_file('sha256', $this->path)) {
            return $this->contentHash = $hash;
        }
        throw new RuntimeException('Cannot calculate file hash');
    }

    /**
     * Get the file URI
     *
     * @throws FileUriGenerationException If the file is in a directory with no URI
     */
    public function uri(): string
    {
        return $this->app()->getService(FileUriGenerator::class)->generate($this);
    }

    /**
     * Get the file absolute URI
     *
     * @throws FileUriGenerationException If the file is in a directory with no URI
     */
    public function absoluteUri(): string
    {
        return $this->app()->getService(FileUriGenerator::class)->generateAbsolute($this);
    }

    /**
     * Set the file scheme
     */
    #[Setter]
    public function setScheme(Scheme $scheme): void
    {
        $this->scheme = $scheme;
    }

    #[Getter]
    public function scheme(): Scheme
    {
        if (isset($this->scheme)) {
            return $this->scheme;
        }

        if ($this->app()->schemes()->has("files.{$this->type()}")) {
            $this->scheme = $this->app()->schemes()->get("files.{$this->type()}");
        }

        return $this->scheme ??= $this->app()->schemes()->get('files.file');
    }

    /**
     * Fill the file with its metadata
     *
     * Metadata with the same name of a property, e.g. `name` or `size`, are kept but do not replace it
     *
     * @param array<string, mixed> $data
     *
     * @internal
     *
     * @since 3.0.0
     */
    public function fill(array $data): void
    {
        foreach ($data as $key => $value) {
            Arr::set($this->data, $key, $value);
        }
    }

    /**
     * Save the file metadata
     *
     * @throws ParseException      If the existing metadata are not valid
     * @throws ValidationException If a modified value is not valid
     *
     * @since 2.4.0
     */
    public function save(): void
    {
        $this->writeMetadata($this->path);
    }

    /**
     * Write the file metadata to the given path
     *
     * @throws ParseException If the existing metadata are not valid
     */
    protected function writeMetadata(string $path): void
    {
        $this->validate(onlyModified: true);

        $data = $this->toStoredData();

        $metadataFile = $path . $this->app()->config()->getString('system.files.metadataExtension');

        // Metadata which are not valid have been ignored, but they must not be lost
        if (FileSystem::exists($metadataFile)) {
            Yaml::parseFile($metadataFile);
        }

        if ($data === []) {
            if (FileSystem::exists($metadataFile)) {
                FileSystem::delete($metadataFile);
            }
            return;
        }

        FileSystem::write($metadataFile, Yaml::encode($data));
    }

    /**
     * Match a MIME type with an array of extensions
     *
     * @param list<string> $extensions
     */
    private function matchExtensions(array $extensions): bool
    {
        $mimeTypes = array_map(MimeType::fromExtension(...), $extensions);
        return in_array($this->mimeType, $mimeTypes, true);
    }
}
