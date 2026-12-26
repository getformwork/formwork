<?php

namespace Formwork\Http\Exceptions;

/**
 * @since 3.0.0
 */
class FileNameTooLongException extends UploadException
{
    public function __construct()
    {
        parent::__construct('File name too long', 'upload.error.fileNameTooLong');
    }
}
