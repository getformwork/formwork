<?php

namespace Formwork\Fields\Types\Traits;

use Formwork\App;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Images\Image;

/**
 * Provides the files of a model which can be selected in a field
 *
 * @since 3.0.0
 */
trait ModelFiles
{
    /**
     * Get the collection of files that can be selected, which are the ones of the site if the model has none of its own
     *
     * @throws InvalidValueException If the field has neither options nor a model
     */
    public function files(): FileCollection
    {
        if ($this->has('options')) {
            return $this->get('options');
        }

        $model = $this->parentCollection()?->model();

        if ($model === null) {
            throw new InvalidValueException(sprintf('Field "%s" of type "%s" must have a model', $this->name(), $this->type()));
        }

        return method_exists($model, 'files') ? $model->files() : App::instance()->site()->files();
    }

    /**
     * Get the field dropdown options
     *
     * @return array<array-key, array{value: string, icon: string, thumb: ?string}>
     */
    public function options(): array
    {
        $fileCollection = $this->files();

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
