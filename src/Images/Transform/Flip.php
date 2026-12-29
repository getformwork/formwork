<?php

namespace Formwork\Images\Transform;

use Formwork\Images\ImageInfo;
use GdImage;
use InvalidArgumentException;

/**
 * Flips an image horizontally, vertically or in both directions
 */
final class Flip extends AbstractTransform
{
    /**
     * Flip directions
     *
     * @var array<string, int>
     */
    private const array DIRECTIONS = [
        'Horizontal' => IMG_FLIP_HORIZONTAL,
        'Vertical'   => IMG_FLIP_VERTICAL,
        'Both'       => IMG_FLIP_BOTH,
    ];

    public function __construct(
        private readonly FlipDirection $flipDirection,
    ) {}

    /**
     * @param array{flipDirection?: FlipDirection, ...} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['flipDirection'] ?? throw new InvalidArgumentException('Missing flip direction'));
    }

    public function apply(GdImage $gdImage, ImageInfo $imageInfo): GdImage
    {
        imageflip($gdImage, self::DIRECTIONS[$this->flipDirection->name]);
        return $gdImage;
    }
}
