<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Types\Traits\ModelImages;

/**
 * Handles the selection of multiple images of the model
 *
 * @since 3.0.0
 */
class ImagesField extends FilesField
{
    use ModelImages;
}
