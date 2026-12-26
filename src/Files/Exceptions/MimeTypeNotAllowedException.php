<?php

namespace Formwork\Files\Exceptions;

use Formwork\Http\Exceptions\UploadException;

/**
 * @since 3.0.0
 */
class MimeTypeNotAllowedException extends UploadException
{
    public function __construct(string $mimeType)
    {
        parent::__construct(sprintf('Invalid mime type %s for file uploads', $mimeType), 'upload.error.mimeType');
    }
}
