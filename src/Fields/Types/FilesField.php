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
        $names = $this->listValue();

        return $this->getFiles()->filter(static fn(File $file): bool => in_array($file->name(), $names, true));
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof FileCollection
            ? array_values($value->map(static fn(File $file): string => $file->name())->toArray())
            : $value;
    }
}
