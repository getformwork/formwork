<?php

namespace Formwork\Images\Transform;

use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Images\ImageInfo;
use GdImage;
use RuntimeException;
use UnexpectedValueException;

/**
 * Interface for image transforms
 */
interface TransformInterface extends ArraySerializable
{
    /**
     * Apply the transform to a `GdImage` instance
     *
     * @throws RuntimeException         If the resulting image cannot be created
     * @throws UnexpectedValueException If the resulting width or height is not positive
     */
    public function apply(GdImage $gdImage, ImageInfo $imageInfo): GdImage;

    /**
     * Get a string encoding the transform arguments
     */
    public function getSpecifier(): string;
}
