<?php

namespace Formwork\Http\Exceptions;

/**
 * Thrown when the destination path of an uploaded file is too long
 *
 * @since 3.0.0
 */
class DestinationPathTooLongException extends UploadException
{
    public function __construct()
    {
        parent::__construct('Destination path too long', 'upload.error.destinationTooLong');
    }
}
