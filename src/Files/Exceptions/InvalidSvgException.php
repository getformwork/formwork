<?php

namespace Formwork\Files\Exceptions;

use Formwork\Http\Exceptions\UploadException;
use Throwable;

/**
 * Thrown when an uploaded SVG image is not valid
 *
 * @since 3.0.0
 */
class InvalidSvgException extends UploadException
{
    public function __construct(Throwable $previous)
    {
        parent::__construct(sprintf('Cannot sanitize SVG image: %s', $previous->getMessage()), 'upload.error.invalidSvg', previous: $previous);
    }
}
