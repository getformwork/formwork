<?php

namespace Formwork\Fields\Types\Traits;

use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Images\Image;

/**
 * Selection among the files of the model to which a field belongs
 *
 * @since 3.0.0
 */
trait ModelFiles
{
    /**
     * Get the collection of files that can be selected
     *
     * @throws InvalidValueException If the field has no options and its model has no files
     */
    public function getFiles(): FileCollection
    {
        if ($this->has('options')) {
            return $this->get('options');
        }

        $model = $this->parent()?->model();

        if ($model === null || !method_exists($model, 'files')) {
            throw new InvalidValueException(sprintf('Field "%s" of type "%s" must have a model with files', $this->name(), $this->type()));
        }

        return $model->files();
    }

    /**
     * Get the field dropdown options
     *
     * @return array<array-key, array{value: string, icon: string, thumb: ?string}>
     */
    public function options(): array
    {
        $fileCollection = $this->getFiles();

        if ($this->has('fileType')) {
            $fileCollection = $fileCollection->filter(fn(File $file): bool => in_array($file->type(), (array) $this->get('fileType'), true));
        }

        return $fileCollection
            ->map(fn(File $file): array => [
                'value' => $file->name(),
                'icon'  => $this->fileIcon($file),
                'thumb' => $file instanceof Image ? $file->square(300, 'contain')->uri() : null,
            ])->toArray();
    }

    /**
     * Get the icon of a dropdown option
     */
    protected function fileIcon(File $file): string
    {
        return "file-{$file->type()}";
    }
}
