<?php

namespace Formwork\Images;

use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Files\File;
use Formwork\Images\ColorProfile\ColorProfile;
use Formwork\Images\Exceptions\UnsupportedFeatureException;
use Formwork\Images\Exceptions\UnsupportedTypeException;
use Formwork\Images\Exif\ExifData;
use Formwork\Images\Handler\AbstractHandler;
use Formwork\Images\Handler\AvifHandler;
use Formwork\Images\Handler\GifHandler;
use Formwork\Images\Handler\JpegHandler;
use Formwork\Images\Handler\PngHandler;
use Formwork\Images\Handler\SvgHandler;
use Formwork\Images\Handler\WebpHandler;
use Formwork\Images\Transform\Blur;
use Formwork\Images\Transform\BlurMode;
use Formwork\Images\Transform\Brightness;
use Formwork\Images\Transform\Colorize;
use Formwork\Images\Transform\Contrast;
use Formwork\Images\Transform\Crop;
use Formwork\Images\Transform\Desaturate;
use Formwork\Images\Transform\EdgeDetect;
use Formwork\Images\Transform\Emboss;
use Formwork\Images\Transform\Flip;
use Formwork\Images\Transform\FlipDirection;
use Formwork\Images\Transform\Invert;
use Formwork\Images\Transform\Pixelate;
use Formwork\Images\Transform\Resize;
use Formwork\Images\Transform\ResizeMode;
use Formwork\Images\Transform\Rotate;
use Formwork\Images\Transform\Scale;
use Formwork\Images\Transform\Sharpen;
use Formwork\Images\Transform\Smoothen;
use Formwork\Images\Transform\TransformCollection;
use Formwork\Utils\FileSystem;
use Formwork\Utils\MimeType;

/**
 * Extends a file with image metadata and transform methods
 */
class Image extends File
{
    protected const string MODEL_IDENTIFIER = 'image';

    /**
     * @final
     */
    #[Getter(export: false)]
    protected AbstractHandler $handler;

    #[Getter(export: false)]
    protected TransformCollection $transforms;

    protected ?string $type = 'image';

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $data    Metadata of the image
     */
    public function __construct(
        string $path,
        protected readonly array $options,
        array $data = [],
    ) {
        parent::__construct($path, $data);
        $this->transforms = new TransformCollection();
    }

    public function __clone()
    {
        $this->transforms = clone $this->transforms;

        if (isset($this->handler)) {
            $this->handler = clone $this->handler;
        }
    }

    #[Getter]
    public function path(): string
    {
        return $this->process()->path;
    }

    /**
     * Rotate the image by a given angle in degrees
     */
    public function rotate(float $angle): self
    {
        $image = clone $this;
        $image->transforms->add(new Rotate($angle));
        return $image;
    }

    /**
     * Flip the image horizontally
     */
    public function flipHorizontal(): self
    {
        $image = clone $this;
        $image->transforms->add(new Flip(FlipDirection::Horizontal));
        return $image;
    }

    /**
     * Flip the image vertically
     */
    public function flipVertical(): self
    {
        $image = clone $this;
        $image->transforms->add(new Flip(FlipDirection::Vertical));
        return $image;
    }

    /**
     * Flip the image both horizontally and vertically
     */
    public function flipBoth(): self
    {
        $image = clone $this;
        $image->transforms->add(new Flip(FlipDirection::Both));
        return $image;
    }

    /**
     * Scale the image by a given factor
     */
    public function scale(float $factor): self
    {
        $image = clone $this;
        $image->transforms->add(new Scale($factor));
        return $image;
    }

    /**
     * Resize the image to a given width and height
     *
     * @param ?int              $width  Target width in pixels
     * @param ?int              $height Target height in pixels
     * @param ResizeMode|string $mode   Resize mode to use
     */
    public function resize(?int $width = null, ?int $height = null, ResizeMode|string $mode = ResizeMode::Cover): self
    {
        if (is_string($mode)) {
            $mode = ResizeMode::from($mode);
        }
        $image = clone $this;
        $image->transforms->add(new Resize($width, $height, $mode));
        return $image;
    }

    /**
     * Resize the image to a square of a given size
     *
     * @param int|null          $size Target size in pixels (`null` for auto)
     * @param ResizeMode|string $mode Resize mode to use
     */
    public function square(?int $size = null, ResizeMode|string $mode = ResizeMode::Cover): self
    {
        $size ??= min($this->info()->width(), $this->info()->height());
        return $this->resize($size, $size, $mode);
    }

    /**
     * Crop the image to a given width and height starting from a given origin
     *
     * @param int $originX Starting X coordinate
     * @param int $originY Starting Y coordinate
     * @param int $width   Width of the crop area
     * @param int $height  Height of the crop area
     */
    public function crop(int $originX, int $originY, int $width, int $height): self
    {
        $image = clone $this;
        $image->transforms->add(new Crop($originX, $originY, $width, $height));
        return $image;
    }

    /**
     * Blur the image by a given amount using a given mode
     */
    public function blur(int $amount, BlurMode $blurMode = BlurMode::Mean): self
    {
        $image = clone $this;
        $image->transforms->add(new Blur($amount, $blurMode));
        return $image;
    }

    /**
     * Adjust the image brightness by a given amount
     */
    public function brightness(int $amount): self
    {
        $image = clone $this;
        $image->transforms->add(new Brightness($amount));
        return $image;
    }

    /**
     * Colorize the image with a given color
     */
    public function colorize(int $red, int $green, int $blue, int $alpha = 0): self
    {
        $image = clone $this;
        $image->transforms->add(new Colorize($red, $green, $blue, $alpha));
        return $image;
    }

    /**
     * Adjust the image contrast by a given amount
     */
    public function contrast(int $amount): self
    {
        $image = clone $this;
        $image->transforms->add(new Contrast($amount));
        return $image;
    }

    /**
     * Desaturate the image
     */
    public function desaturate(): self
    {
        $image = clone $this;
        $image->transforms->add(new Desaturate());
        return $image;
    }

    /**
     * Detect edges in the image
     */
    public function edgedetect(): self
    {
        $image = clone $this;
        $image->transforms->add(new EdgeDetect());
        return $image;
    }

    /**
     * Emboss the image
     */
    public function emboss(): self
    {
        $image = clone $this;
        $image->transforms->add(new Emboss());
        return $image;
    }

    /**
     * Invert the image colors
     */
    public function invert(): self
    {
        $image = clone $this;
        $image->transforms->add(new Invert());
        return $image;
    }

    /**
     * Pixelate the image by a given amount
     */
    public function pixelate(int $amount): self
    {
        $image = clone $this;
        $image->transforms->add(new Pixelate($amount));
        return $image;
    }

    /**
     * Sharpen the image
     */
    public function sharpen(): self
    {
        $image = clone $this;
        $image->transforms->add(new Sharpen());
        return $image;
    }

    /**
     * Smooth the image
     */
    public function smoothen(): self
    {
        $image = clone $this;
        $image->transforms->add(new Smoothen());
        return $image;
    }

    /**
     * Check if the image has a color profile
     */
    public function hasColorProfile(): bool
    {
        return $this->handler()->hasColorProfile();
    }

    /**
     * Get the color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profiles
     *
     * @return ColorProfile|null Color profile, or `null` if the image does not have one
     */
    #[Getter(export: false)]
    public function getColorProfile(): ?ColorProfile
    {
        return $this->handler()->getColorProfile();
    }

    /**
     * Set the color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profiles
     */
    #[Setter]
    public function setColorProfile(ColorProfile $colorProfile): void
    {
        $this->handler()->setColorProfile($colorProfile);
    }

    /**
     * Remove the color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profiles
     */
    public function removeColorProfile(): void
    {
        $this->handler()->removeColorProfile();
    }

    /**
     * Check if the image has EXIF data
     */
    public function hasExifData(): bool
    {
        return $this->handler()->hasExifData();
    }

    /**
     * Get the EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     *
     * @return ExifData|null EXIF data, or `null` if the image does not have them
     */
    #[Getter(export: false)]
    public function getExifData(): ?ExifData
    {
        return $this->handler()->getExifData();
    }

    /**
     * Set the EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     */
    #[Setter]
    public function setExifData(ExifData $exifData): void
    {
        $this->handler()->setExifData($exifData);
    }

    /**
     * Remove the EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     */
    public function removeExifData(): void
    {
        $this->handler()->removeExifData();
    }

    /**
     * Save the image and its metadata
     *
     * The image is encoded again only if it has transforms. Other instances of the same file,
     * like the image a transformed copy comes from, keep the data they have already read
     *
     * @throws UnsupportedTypeException    If the image type is unsupported
     * @throws UnsupportedFeatureException If the image does not support transforms or the conversion to another type
     */
    public function save(): void
    {
        // Encoding the image again would degrade its quality, while only its metadata could have changed
        if ($this->transforms->isEmpty()) {
            parent::save();
            return;
        }

        $this->validate(onlyModified: true);

        $this->saveAs($this->path, saveMetadata: true);
    }

    /**
     * Process the image and return a new instance
     *
     * @param bool $forceCache                  Whether to save the image in the cache even if no processing is needed
     * @param bool $ignoreUnsupportedTransforms Whether to discard pending transforms if the image type does not support them
     *
     * @throws UnsupportedTypeException    If the image type is unsupported
     * @throws UnsupportedFeatureException If the image does not support transforms or the conversion to another type
     */
    public function process(?string $mimeType = null, bool $forceCache = false, bool $ignoreUnsupportedTransforms = false): Image
    {
        $mimeType ??= $this->mimeType();

        if ($ignoreUnsupportedTransforms && !$this->transforms->isEmpty() && !$this->handler()->supportsTransforms()) {
            $image = clone $this;
            $image->transforms = new TransformCollection();
            return $image->process($mimeType, $forceCache);
        }

        if (!$forceCache && $mimeType === $this->mimeType() && ($this->transforms->isEmpty() || !$this->handler()->supportsTransforms())) {
            return $this;
        }

        $directory = FileSystem::joinPaths($this->options['processPath'], $this->getHash($mimeType));

        if (!FileSystem::isDirectory($directory, assertExists: false)) {
            FileSystem::createDirectory($directory, recursive: true);
        }

        $path = FileSystem::joinPaths($directory, FileSystem::name($this->path) . '.' . MimeType::toExtension($mimeType));

        if (!FileSystem::exists($path)) {
            $this->saveAs($path, $mimeType);
        }

        $image = new Image($path, $this->options, $this->data);

        unset($this->handler);

        return $image;
    }

    /**
     * Convert the image to GIF
     */
    public function toGif(): Image
    {
        return $this->process('image/gif');
    }

    /**
     * Convert the image to JPEG
     */
    public function toJpeg(): Image
    {
        return $this->process('image/jpeg');
    }

    /**
     * Convert the image to PNG
     */
    public function toPng(): Image
    {
        return $this->process('image/png');
    }

    /**
     * Convert the image to WebP
     */
    public function toWebp(): Image
    {
        return $this->process('image/webp');
    }

    /**
     * Convert the image to AVIF
     */
    public function toAvif(): Image
    {
        return $this->process('image/avif');
    }

    /**
     * Save the image to a given path with a given MIME type
     *
     * @param bool $saveMetadata Whether to save also the image metadata
     *
     * @throws UnsupportedTypeException    If the image type is unsupported
     * @throws UnsupportedFeatureException If the image does not support transforms or the conversion to another type
     */
    public function saveAs(string $path, ?string $mimeType = null, bool $saveMetadata = false): void
    {
        $mimeType ??= $this->mimeType();

        $handler = match ($mimeType) {
            'image/jpeg'    => JpegHandler::class,
            'image/png'     => PngHandler::class,
            'image/gif'     => GifHandler::class,
            'image/webp'    => WebpHandler::class,
            'image/avif'    => AvifHandler::class,
            'image/svg+xml' => SvgHandler::class,
            default         => throw new UnsupportedTypeException(sprintf('Unsupported image type %s', $mimeType)),
        };

        if (!$this->handler()->supportsTransforms()) {
            if (!$this->transforms->isEmpty()) {
                throw new UnsupportedFeatureException(sprintf('Image type %s does not support transformations', $this->mimeType()));
            }

            if ($mimeType !== $this->mimeType()) {
                throw new UnsupportedFeatureException(sprintf('Unsupported image conversion from %s to %s', $this->mimeType(), $mimeType));
            }

            // Images that cannot be transformed are saved as they are
            $this->handler()->saveAs($path);
        } else {
            $this->handler()->process($this->transforms, $handler)->saveAs($path);
        }

        // The handler and the transforms of the image are outdated after replacing its file
        if ($path === $this->path) {
            $this->transforms = new TransformCollection();
            unset($this->handler);
        }

        if ($saveMetadata) {
            $this->writeMetadata($path);
        }
    }

    /**
     * Get the image info
     */
    #[Getter]
    public function info(): ImageInfo
    {
        return $this->handler()->getInfo();
    }

    /**
     * Get the image width, computed after applying the transforms, if any
     * To get the original image width, use `info()->width()`.
     *
     * @since 2.1.0
     */
    #[Getter]
    public function width(): int
    {
        return $this->process()->info()->width();
    }

    /**
     * Get the image height, computed after applying the transforms, if any
     * To get the original image height, use `info()->height()`.
     *
     * @since 2.1.0
     */
    #[Getter]
    public function height(): int
    {
        return $this->process()->info()->height();
    }

    /**
     * Get the image hash based on its path, transforms and format
     *
     * @throws UnsupportedTypeException If the image type is unsupported
     */
    protected function getHash(?string $mimeType = null): string
    {
        $mimeType ??= $this->mimeType();

        $format = match ($mimeType) {
            'image/jpeg'    => $mimeType . $this->options['jpegQuality'] . $this->options['jpegProgressive'] . $this->options['preserveColorProfile'] . $this->options['preserveExifData'],
            'image/png'     => $mimeType . $this->options['pngCompression'] . $this->options['preserveColorProfile'] . $this->options['preserveExifData'],
            'image/webp'    => $mimeType . $this->options['webpQuality'] . $this->options['preserveColorProfile'] . $this->options['preserveExifData'],
            'image/avif'    => $mimeType . $this->options['avifQuality'] . $this->options['preserveColorProfile'] . $this->options['preserveExifData'],
            'image/gif'     => $mimeType . $this->options['gifColors'],
            'image/svg+xml' => $mimeType,
            default         => throw new UnsupportedTypeException(sprintf('Unsupported image type %s', $mimeType)),
        };

        return substr(hash('sha256', $this->path . $this->transforms->getSpecifier() . $format . FileSystem::lastModifiedTime($this->path)), 0, 32);
    }

    /**
     * Get the handler for the image
     */
    protected function handler(): AbstractHandler
    {
        return $this->handler ??= $this->createHandler();
    }

    /**
     * Create the handler for the image according to its MIME type
     *
     * @throws UnsupportedTypeException If the image type is unsupported
     */
    protected function createHandler(): AbstractHandler
    {
        return match ($this->mimeType()) {
            'image/jpeg'    => JpegHandler::fromPath($this->path, $this->options),
            'image/png'     => PngHandler::fromPath($this->path, $this->options),
            'image/gif'     => GifHandler::fromPath($this->path, $this->options),
            'image/webp'    => WebpHandler::fromPath($this->path, $this->options),
            'image/avif'    => AvifHandler::fromPath($this->path, $this->options),
            'image/svg+xml' => SvgHandler::fromPath($this->path, $this->options),
            default         => throw new UnsupportedTypeException('Unsupported image type'),
        };
    }
}
