<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Types\Traits\ModelFiles;
use Formwork\Files\File;
use Formwork\Files\FileCollection;

/**
 * @since 3.0.0
 */
class FilesField extends ListField
{
    use ModelFiles;

    public function return(): FileCollection
    {
        return $this->getFiles()->filter(fn(File $file): bool => in_array($file->name(), $this->value(), true));
    }
}
