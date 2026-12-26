<?php

namespace Formwork\Http\Exceptions;

use Formwork\Http\Files\UploadedFile;

/**
 * Thrown when PHP reports an error about the upload
 *
 * @since 3.0.0
 */
class UploadFailedException extends UploadException
{
    public function __construct(UploadedFile $uploadedFile)
    {
        parent::__construct(sprintf('Cannot upload file "%s": %s', $uploadedFile->fieldName(), $uploadedFile->getErrorMessage()), $uploadedFile->getErrorTranslationString());
    }
}
