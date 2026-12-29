<?php

namespace Formwork\Images\Handler;

use Formwork\Images\ColorProfile\ColorProfile;
use Formwork\Images\ColorProfile\ColorSpace;
use Formwork\Images\Decoder\DecoderInterface;
use Formwork\Images\Exceptions\UnsupportedFeatureException;
use Formwork\Images\Transform\TransformCollection;
use Formwork\Utils\FileSystem;
use GdImage;
use RuntimeException;
use UnexpectedValueException;

/**
 * Base class of all image handlers, which processes and saves images
 */
abstract class AbstractHandler implements HandlerInterface
{
    protected readonly DecoderInterface $decoder;

    /**
     * Handler options
     *
     * @var array<string, mixed>
     */
    protected readonly array $options;

    public function __construct(
        protected string $data,
        array $options = [],
    ) {
        $this->decoder = $this->getDecoder();
        $this->options = [...$this->defaults(), ...$options];
    }

    public static function fromPath(string $path, array $options = []): static
    {
        // @phpstan-ignore new.staticInAbstractClassStaticMethod
        return new static(FileSystem::read($path), $options);
    }

    public static function fromGdImage(GdImage $gdImage, array $options = []): static
    {
        // @phpstan-ignore new.staticInAbstractClassStaticMethod
        $static = new static('', $options);
        $static->setDataFromGdImage($gdImage);
        return $static;
    }

    public function getData(): string
    {
        return $this->data;
    }

    public function getSize(): int
    {
        return strlen($this->data);
    }

    public function saveAs(string $path): void
    {
        FileSystem::write($path, $this->data);
    }

    public function process(?TransformCollection $transformCollection = null, ?string $handler = null): AbstractHandler
    {
        if (!$this->supportsTransforms()) {
            throw new RuntimeException(sprintf('Image handler of type %s does not support transforms for the current image', static::class));
        }

        // Only processing needs GD, since the decoders read the image info and metadata by themselves
        if (!extension_loaded('gd')) {
            throw new RuntimeException(sprintf('%s() requires the extension "gd" to be enabled', __METHOD__));
        }

        $handler ??= static::class;

        if (!is_subclass_of($handler, self::class)) {
            throw new UnexpectedValueException(sprintf('Invalid handler of type %s, only instances of %s are allowed', get_debug_type($handler), self::class));
        }

        if ($handler === static::class && $transformCollection === null) {
            return $this;
        }

        $imageInfo = $this->getInfo();

        if ($this->options['preserveColorProfile'] && $this->hasColorProfile() && $handler::supportsColorProfile()) {
            $colorProfile = $this->getRgbColorProfile();
        }

        if ($this->options['preserveExifData'] && $this->hasExifData() && $handler::supportsExifData()) {
            $ExifData = $this->getExifData();
        }

        $image = $this->toGdImage();

        if ($transformCollection !== null) {
            foreach ($transformCollection as $transform) {
                $image = $transform->apply($image, $imageInfo);
            }
        }

        // A new handler is always made, so that the data of the processed image does not replace the one of the original image
        /**
         * @var AbstractHandler
         */
        $instance = $handler::fromGdImage($image, $this->options);

        if (isset($colorProfile)) {
            $instance->setColorProfile($colorProfile);
        }

        if (isset($ExifData)) {
            $instance->setExifData($ExifData);
        }

        return $instance;
    }

    /**
     * Get the handler default options
     *
     * @return array{
     *     jpegQuality: int,
     *     jpegProgressive: bool,
     *     pngCompression: int,
     *     webpQuality: int,
     *     avifQuality: int,
     *     gifColors: int,
     *     preserveColorProfile: bool,
     *     preserveExifData: bool
     * }
     */
    protected function defaults(): array
    {
        return [
            'jpegQuality'          => -1,
            'jpegProgressive'      => false,
            'pngCompression'       => -1,
            'webpQuality'          => -1,
            'avifQuality'          => -1,
            'gifColors'            => 256,
            'preserveColorProfile' => true,
            'preserveExifData'     => true,
        ];
    }

    /**
     * Get the image decoder
     */
    abstract protected function getDecoder(): DecoderInterface;

    /**
     * Set the image data from a GD image
     *
     * @throws RuntimeException            If the image cannot be encoded
     * @throws UnexpectedValueException    If the encoded image is empty
     * @throws UnsupportedFeatureException If the image type cannot be obtained from GD images
     */
    abstract protected function setDataFromGdImage(GdImage $gdImage): void;

    /**
     * Get the image as a GD image
     *
     * @throws UnexpectedValueException If the image data is not valid
     */
    protected function toGdImage(): GdImage
    {
        if (($image = @imagecreatefromstring($this->data)) === false) {
            throw new UnexpectedValueException('Invalid image data');
        }

        return $image;
    }

    /**
     * Get the color profile only if it describes RGB data, as processed images are always RGB
     */
    private function getRgbColorProfile(): ?ColorProfile
    {
        $colorProfile = $this->getColorProfile();

        try {
            return $colorProfile?->colorSpace() === ColorSpace::RGB ? $colorProfile : null;
        } catch (UnexpectedValueException) {
            return null;
        }
    }
}
