<?php

namespace Formwork\Files\Events;

use Formwork\Events\Event;
use Formwork\Files\File;

/**
 * @since 2.5.0
 */
class FileAfterReplaceEvent extends Event
{
    public function __construct(File $file)
    {
        parent::__construct('fileAfterReplace', ['file' => $file]);
    }

    /**
     * Get the replaced file
     */
    public function file(): File
    {
        return $this->data['file'];
    }
}
