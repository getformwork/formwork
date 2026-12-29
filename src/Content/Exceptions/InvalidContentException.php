<?php

namespace Formwork\Content\Exceptions;

use Throwable;
use UnexpectedValueException;

/**
 * Thrown when the content file of a page or of another item is not valid
 *
 * @since 3.0.0
 */
final class InvalidContentException extends UnexpectedValueException
{
    public function __construct(
        string $message,
        private readonly string $path,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    /**
     * Get the path of the content file
     */
    public function path(): string
    {
        return $this->path;
    }
}
