<?php

namespace Formwork\Http\Exceptions;

/**
 * @since 3.0.0
 */
class FileAlreadyExistsException extends UploadException
{
    public function __construct(string $filename)
    {
        parent::__construct(sprintf('File "%s" already exists', $filename), 'upload.error.alreadyExists');
    }
}
