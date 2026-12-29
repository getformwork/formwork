<?php

namespace Formwork\Files\Events;

use Formwork\Events\Event;
use Formwork\Files\File;

/**
 * Dispatched after a file has been deleted
 *
 * @since 2.5.0
 */
class FileAfterDeleteEvent extends Event
{
    public function __construct(File $file)
    {
        parent::__construct('fileAfterDelete', ['file' => $file]);
    }

    /**
     * Get the deleted file, whose path no longer exists
     */
    public function file(): File
    {
        return $this->data['file'];
    }
}
