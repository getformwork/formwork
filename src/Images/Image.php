<?php

namespace Formwork\Images;

use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Files\File;
use Formwork\Images\ColorProfile\ColorProfile;
use Formwork\Images\Exception\UnsupportedConversionException;
use Formwork\Images\Exception\UnsupportedTransformsException;
use Formwork\Images\Exception\UnsupportedTypeException;
use Formwork\Images\Exif\ExifData;
use Formwork\Images\Handler\AbstractHandler;
use Formwork\Images\Handler\AvifHandler;
use Formwork\Images\Handler\Exceptions\UnsupportedFeatureException;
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

class Image extends File
{
    protected const string MODEL_IDENTIFIER = 'image';

    /**
     * @final
     */
    #[Getter(export: false)]
    protected AbstractHandler $handler;

    protected ImageInfo $info;

    #[Getter(export: false)]
    protected TransformCollection $transforms;

    protected ?string $type = 'image';

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        string $path,
        protected array $options,
    ) {
        parent::__construct($path);
        $this->transforms = new TransformCollection();
    }

    public function __clone()
    {
        $this->transforms = clone $this->transforms;

        if (isset($this->handler)) {
            $this->handler = clone $this->handler;
        }

        // Fields are bound to the original image, so they are rebuilt from the copied data
        if (isset($this->fields)) {
            $this->fields = $this->scheme()->fields();
            $this->fields->setModel($this);
            $this->fields->setValues($this->data);
        }
    }

    #[Getter]
    public function path(): string
    {
        return $this->process()->path;
    }

    /**
     * Rotate image by a given angle in degrees
     */
    public function rotate(float $angle): self
    {
        $image = clone $this;
        $image->transforms->add(new Rotate($angle));
        return $image;
    }

    /**
     * Flip image horizontally
     */
    public function flipHorizontal(): self
    {
        $image = clone $this;
        $image->transforms->add(new Flip(FlipDirection::Horizontal));
        return $image;
    }

    /**
     * Flip image vertically
     */
    public function flipVertical(): self
    {
        $image = clone $this;
        $image->transforms->add(new Flip(FlipDirection::Vertical));
        return $image;
    }

    /**
     * Flip image both horizontally and vertically
     */
    public function flipBoth(): self
    {
        $image = clone $this;
        $image->transforms->add(new Flip(FlipDirection::Both));
        return $image;
    }

    /**
     * Scale image by a given factor
     */
    public function scale(float $factor): self
    {
        $image = clone $this;
        $image->transforms->add(new Scale($factor));
        return $image;
    }

    /**
     * Resize image to a given width and height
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
     * Resize image to a square of a given size
     *
     * @param int|null          $size Target size in pixels (null for auto)
     * @param ResizeMode|string $mode Resize mode to use
     */
    public function square(?int $size = null, ResizeMode|string $mode = ResizeMode::Cover): self
    {
        $size ??= min($this->info()->width(), $this->info()->height());
        return $this->resize($size, $size, $mode);
    }

    /**
     * Crop image to a given width and height starting from a given origin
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
     * Blur image by a given amount using a given mode
     */
    public function blur(int $amount, BlurMode $blurMode = BlurMode::Mean): self
    {
        $image = clone $this;
        $image->transforms->add(new Blur($amount, $blurMode));
        return $image;
    }

    /**
     * Adjust image brightness by a given amount
     */
    public function brightness(int $amount): self
    {
        $image = clone $this;
        $image->transforms->add(new Brightness($amount));
        return $image;
    }

    /**
     * Colorize image with a given color
     */
    public function colorize(int $red, int $green, int $blue, int $alpha = 0): self
    {
        $image = clone $this;
        $image->transforms->add(new Colorize($red, $green, $blue, $alpha));
        return $image;
    }

    /**
     * Adjust image contrast by a given amount
     */
    public function contrast(int $amount): self
    {
        $image = clone $this;
        $image->transforms->add(new Contrast($amount));
        return $image;
    }

    /**
     * Desaturate image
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
     * Emboss image
     */
    public function emboss(): self
    {
        $image = clone $this;
        $image->transforms->add(new Emboss());
        return $image;
    }

    /**
     * Invert image colors
     */
    public function invert(): self
    {
        $image = clone $this;
        $image->transforms->add(new Invert());
        return $image;
    }

    /**
     * Pixelate image by a given amount
     */
    public function pixelate(int $amount): self
    {
        $image = clone $this;
        $image->transforms->add(new Pixelate($amount));
        return $image;
    }

    /**
     * Sharpen image
     */
    public function sharpen(): self
    {
        $image = clone $this;
        $image->transforms->add(new Sharpen());
        return $image;
    }

    /**
     * Smoothen image
     */
    public function smoothen(): self
    {
        $image = clone $this;
        $image->transforms->add(new Smoothen());
        return $image;
    }

    /**
     * Return whether the image has a color profile
     */
    public function hasColorProfile(): bool
    {
        return $this->handler()->hasColorProfile();
    }

    /**
     * Get color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profiles
     */
    #[Getter(export: false)]
    public function getColorProfile(): ?ColorProfile
    {
        return $this->handler()->getColorProfile();
    }

    /**
     * Set color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profiles
     */
    #[Setter]
    public function setColorProfile(ColorProfile $colorProfile): void
    {
        $this->handler()->setColorProfile($colorProfile);
    }

    /**
     * Remove color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profiles
     */
    public function removeColorProfile(): void
    {
        $this->handler()->removeColorProfile();
    }

    /**
     * Return whether the image has EXIF data
     */
    public function hasExifData(): bool
    {
        return $this->handler()->hasExifData();
    }

    /**
     * Get EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     */
    #[Getter(export: false)]
    public function getExifData(): ?ExifData
    {
        return $this->handler()->getExifData();
    }

    /**
     * Set EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     */
    #[Setter]
    public function setExifData(ExifData $exifData): void
    {
        $this->handler()->setExifData($exifData);
    }

    /**
     * Remove EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     */
    public function removeExifData(): void
    {
        $this->handler()->removeExifData();
    }

    /**
     * Save image and its metadata
     *
     * The image is encoded again only if it has transforms. Other instances of the same file,
     * like the image a transformed copy comes from, keep the data they have already read
     */
    public function save(): void
    {
        // Encoding the image again would degrade its quality, while only its metadata could have changed
        if ($this->transforms->isEmpty()) {
            parent::save();
            return;
        }

        $this->saveAs($this->path, saveMetadata: true);
    }

    /**
     * Perform image processing and return a new Image instance
     *
     * @param bool $forceCache                  Whether to save the image in the cache even if no processing is needed
     * @param bool $ignoreUnsupportedTransforms Whether to discard pending transforms if the image type does not support them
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

        $dir = FileSystem::joinPaths($this->options['processPath'], $this->getHash($mimeType));

        if (!FileSystem::isDirectory($dir, assertExists: false)) {
            FileSystem::createDirectory($dir, recursive: true);
        }

        $path = FileSystem::joinPaths($dir, FileSystem::name($this->path) . '.' . MimeType::toExtension($mimeType));

        if (!FileSystem::exists($path)) {
            $this->saveAs($path, $mimeType);
        }

        $image = new Image($path, $this->options);
        $image->data = $this->data;

        // Images not created by the file factory have no URI generator
        if (isset($this->uriGenerator)) {
            $image->uriGenerator = $this->uriGenerator;
        }

        unset($this->handler);

        return $image;
    }

    /**
     * Convert image to GIF
     */
    public function toGif(): Image
    {
        return $this->process('image/gif');
    }

    /**
     * Convert image to JPEG
     */
    public function toJpeg(): Image
    {
        return $this->process('image/jpeg');
    }

    /**
     * Convert image to PNG
     */
    public function toPng(): Image
    {
        return $this->process('image/png');
    }

    /**
     * Convert image to WebP
     */
    public function toWebp(): Image
    {
        return $this->process('image/webp');
    }

    /**
     * Convert image to AVIF
     */
    public function toAvif(): Image
    {
        return $this->process('image/avif');
    }

    /**
     * Save image to a given path with a given MIME type
     *
     * @throws UnsupportedTypeException       If the image type is unsupported
     * @throws UnsupportedTransformsException If the image transforms are not supported
     * @throws UnsupportedConversionException If the image conversion is not supported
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
                throw new UnsupportedTransformsException(sprintf('Image type %s does not support transformations', $this->mimeType()));
            }

            if ($mimeType !== $this->mimeType()) {
                throw new UnsupportedConversionException(sprintf('Unsupported image conversion from %s to %s', $this->mimeType(), $mimeType));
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
     * Get image info
     */
    #[Getter]
    public function info(): ImageInfo
    {
        return $this->handler()->getInfo();
    }

    /**
     * Get image width. The width is computed after applying transforms (if any).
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
     * Get image height. The height is computed after applying transforms (if any).
     * To get the original image height, use `info()->height()`.
     *
     * @since 2.1.0
     */
    #[Getter]
    public function height(): int
    {
        return $this->process()->info()->height();
    }

    public function toArray(): array
    {
        $data = [
            ...parent::toArray(),
            'imageInfo' => $this->info()->toArray(), // @todo Remove in Formwork 3.0.0
            'uri'       => $this->uri(),  // @todo Remove in Formwork 3.0.0
        ];
        ksort($data);
        return $data;
    }

    /**
     * Get image hash based on its path, transforms and format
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
     * Get handler for the image
     */
    protected function handler(): AbstractHandler
    {
        return $this->handler ??= $this->getHandler();
    }

    /**
     * Get handler for the image according to its MIME type
     *
     * @throws UnsupportedTypeException If the image type is unsupported
     */
    protected function getHandler(): AbstractHandler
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
