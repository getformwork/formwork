<?php

namespace Formwork\Log\Formatter;

use DateTimeInterface;
use Psr\Log\LogLevel;

/**
 * Interface for log formatters
 *
 * @since 2.3.0
 */
interface FormatterInterface
{
    /**
     * Format a log entry
     *
     * @param LogLevel::*  $level
     * @param array<mixed> $context
     */
    public function format(DateTimeInterface $datetime, string $level, string $message, array $context): string;
}
