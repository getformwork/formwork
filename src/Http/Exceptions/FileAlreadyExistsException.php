<?php

namespace Formwork\Http\Exceptions;

/**
 * Thrown when an uploaded file would replace an existing one
 *
 * @since 3.0.0
 */
class FileAlreadyExistsException extends UploadException
{
    public function __construct(string $filename)
    {
        parent::__construct(sprintf('File "%s" already exists', $filename), 'upload.error.alreadyExists');
    }
}
