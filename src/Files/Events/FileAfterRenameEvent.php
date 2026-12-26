<?php

namespace Formwork\Files\Events;

use Formwork\Events\Event;
use Formwork\Files\File;

/**
 * Dispatched after a file has been renamed, with its previous path
 *
 * @since 2.5.0
 */
class FileAfterRenameEvent extends Event
{
    public function __construct(File $file, string $previousPath)
    {
        parent::__construct('fileAfterRename', ['file' => $file, 'previousPath' => $previousPath]);
    }

    /**
     * Get the renamed file
     */
    public function file(): File
    {
        return $this->data['file'];
    }

    /**
     * Get the path of the file before it was renamed
     */
    public function previousPath(): string
    {
        return $this->data['previousPath'];
    }
}
