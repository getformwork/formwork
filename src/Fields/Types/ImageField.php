<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Types\Traits\ModelImages;
use Formwork\Images\Image;

/**
 * Handles the selection of an image of the model
 *
 * @since 3.0.0
 */
class ImageField extends FileField
{
    use ModelImages;

    public function toValue(): ?Image
    {
        $file = parent::toValue();

        return $file instanceof Image ? $file : null;
    }
}
