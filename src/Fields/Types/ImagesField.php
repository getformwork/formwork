<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Types\Traits\ModelImages;

/**
 * Field to select multiple images of the model
 *
 * @since 3.0.0
 */
class ImagesField extends FilesField
{
    use ModelImages;
}
