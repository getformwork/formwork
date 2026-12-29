<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Types\Traits\ModelFiles;
use Formwork\Files\File;
use Formwork\Files\FileCollection;

/**
 * Handles the selection of multiple files of the model
 *
 * @since 3.0.0
 */
class FilesField extends ListField
{
    use ModelFiles;

    public function toValue(): FileCollection
    {
        $files = $this->files();

        // The files are in the order in which they have been selected
        return new FileCollection(array_values(array_filter(array_map($files->get(...), $this->listValue()))));
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof FileCollection
            ? array_values($value->map(static fn(File $file): string => $file->name())->toArray())
            : $value;
    }
}
