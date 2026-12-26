<?php

namespace Formwork\Http\Exceptions;

/**
 * Thrown when an uploaded file cannot be moved to its destination
 *
 * @since 3.0.0
 */
class UploadedFileMoveException extends UploadException
{
    public function __construct()
    {
        parent::__construct('Cannot move uploaded file to destination', 'upload.error.cannotMoveToDestination');
    }
}
