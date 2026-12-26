<?php

namespace Formwork\Files\Exceptions;

use Formwork\Http\Exceptions\UploadException;

/**
 * Thrown when the destination is outside the folders where files can be uploaded
 *
 * @since 3.0.0
 */
class DestinationNotAllowedException extends UploadException
{
    public function __construct()
    {
        parent::__construct('Invalid destination path', 'upload.error.cannotMoveToDestination');
    }
}
