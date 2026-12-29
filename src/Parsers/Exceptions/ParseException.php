<?php

namespace Formwork\Parsers\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown when a string or a file cannot be parsed
 *
 * @since 3.0.0
 */
final class ParseException extends RuntimeException
{
    /**
     * @param string      $reason     Description of the error, without its position
     * @param int|null    $parsedLine Line of the error starting from 1, or `null` if unknown
     * @param string|null $parsedFile Path of the parsed file, or `null` if it is a string
     */
    public function __construct(
        private readonly string $reason,
        private readonly ?int $parsedLine = null,
        ?string $parsedFile = null,
        ?Throwable $previous = null,
    ) {
        $message = rtrim($reason, '.');

        if ($parsedFile !== null) {
            $message .= sprintf(' in "%s"', $parsedFile);
        }

        if ($parsedLine !== null) {
            $message .= sprintf(' at line %d', $parsedLine);
        }

        parent::__construct($message, previous: $previous);
    }

    /**
     * Get the line of the error, or `null` if unknown
     */
    public function parsedLine(): ?int
    {
        return $this->parsedLine;
    }

    /**
     * Get the same exception with the position of the error in a file
     */
    public function withPosition(string $file, ?int $line): self
    {
        return new self($this->reason, $line, $file, $this->getPrevious());
    }
}
