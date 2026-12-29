<?php

namespace Formwork\Images\Handler;

use Formwork\Images\ColorProfile\ColorProfile;
use Formwork\Images\Exceptions\UnsupportedFeatureException;
use Formwork\Images\Exif\ExifData;
use Formwork\Images\ImageInfo;
use Formwork\Images\Transform\TransformCollection;
use GdImage;
use RuntimeException;
use UnexpectedValueException;

/**
 * Interface for image format handlers
 */
interface HandlerInterface
{
    /**
     * @param array<string, mixed> $options
     */
    public function __construct(string $data, array $options = []);

    /**
     * Create an image handler from the given file path
     *
     * @param array<string, mixed> $options
     */
    public static function fromPath(string $path, array $options = []): HandlerInterface;

    /**
     * Create an image handler from a GD image
     *
     * @param array<string, mixed> $options
     */
    public static function fromGdImage(GdImage $gdImage, array $options = []): HandlerInterface;

    /**
     * Get the image info as an array
     *
     * @throws UnexpectedValueException If the image data is not valid
     */
    public function getInfo(): ImageInfo;

    /**
     * Check if the image handler supports transforms
     */
    public function supportsTransforms(): bool;

    /**
     * Check if the image handler supports color profiles
     */
    public static function supportsColorProfile(): bool;

    /**
     * Check if the image has a color profile
     */
    public function hasColorProfile(): bool;

    /**
     * Get the color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profile
     * @throws UnexpectedValueException    If the color profile is not complete
     *
     * @return ColorProfile|null Color profile, or `null` if the image does not have one
     */
    public function getColorProfile(): ?ColorProfile;

    /**
     * Set the color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profile
     */
    public function setColorProfile(ColorProfile $colorProfile): void;

    /**
     * Remove the color profile
     *
     * @throws UnsupportedFeatureException If the image does not support color profile
     */
    public function removeColorProfile(): void;

    /**
     * Check if the image handler supports EXIF data
     */
    public static function supportsExifData(): bool;

    /**
     * Check if the image has EXIF data
     */
    public function hasExifData(): bool;

    /**
     * Get the EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     *
     * @return ExifData|null EXIF data, or `null` if the image does not have them
     */
    public function getExifData(): ?ExifData;

    /**
     * Set the EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     */
    public function setExifData(ExifData $exifData): void;

    /**
     * Remove the EXIF data
     *
     * @throws UnsupportedFeatureException If the image does not support EXIF data
     */
    public function removeExifData(): void;

    /**
     * Get the image data
     */
    public function getData(): string;

    /**
     * Get the image size in bytes
     */
    public function getSize(): int;

    /**
     * Save the image to a different path
     */
    public function saveAs(string $path): void;

    /**
     * Process the image with optional transforms and a different handler
     *
     * @throws RuntimeException         If the image does not support transforms or the `gd` extension is not loaded
     * @throws UnexpectedValueException If the handler is not valid
     */
    public function process(?TransformCollection $transformCollection = null, ?string $handler = null): self;
}
