<?php

namespace Formwork\Files\Exceptions;

use Formwork\Http\Exceptions\UploadException;

/**
 * @since 3.0.0
 */
class InvalidFileNameException extends UploadException
{
    public function __construct()
    {
        parent::__construct('Invalid file name', 'upload.error.fileName');
    }
}
