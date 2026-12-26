<?php

namespace Formwork\Http\Exceptions;

/**
 * @since 3.0.0
 */
class DestinationPathTooLongException extends UploadException
{
    public function __construct()
    {
        parent::__construct('Destination path too long', 'upload.error.destinationTooLong');
    }
}
