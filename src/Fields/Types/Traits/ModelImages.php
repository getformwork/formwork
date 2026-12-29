<?php

namespace Formwork\Fields\Types\Traits;

use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Images\Image;

/**
 * Provides the images of a model which can be selected in a field
 *
 * @since 3.0.0
 */
trait ModelImages
{
    public function files(): FileCollection
    {
        return parent::files()->filter(static fn(File $file): bool => $file instanceof Image);
    }

    /**
     * Get the collection of images that can be selected
     */
    public function images(): FileCollection
    {
        return $this->files();
    }

    protected function fileIcon(File $file): string
    {
        return 'image';
    }
}
