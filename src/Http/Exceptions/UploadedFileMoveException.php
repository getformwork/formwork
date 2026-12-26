<?php

namespace Formwork\Http\Exceptions;

/**
 * @since 3.0.0
 */
class UploadedFileMoveException extends UploadException
{
    public function __construct()
    {
        parent::__construct('Cannot move uploaded file to destination', 'upload.error.cannotMoveToDestination');
    }
}
