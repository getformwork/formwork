<?php

namespace Formwork\Files\Events;

use Formwork\Events\Event;
use Formwork\Files\File;

/**
 * @since 2.5.0
 */
class FileAfterUploadEvent extends Event
{
    public function __construct(File $file)
    {
        parent::__construct('fileAfterUpload', ['file' => $file]);
    }

    /**
     * Get the uploaded file
     */
    public function file(): File
    {
        return $this->data['file'];
    }
}
