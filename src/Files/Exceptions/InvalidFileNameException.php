<?php

namespace Formwork\Files\Exceptions;

use Formwork\Http\Exceptions\UploadException;

/**
 * Thrown when the name of an uploaded file is not valid
 *
 * @since 3.0.0
 */
class InvalidFileNameException extends UploadException
{
    public function __construct()
    {
        parent::__construct('Invalid file name', 'upload.error.fileName');
    }
}
