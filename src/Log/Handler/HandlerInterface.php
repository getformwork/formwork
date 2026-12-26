<?php

namespace Formwork\Log\Handler;

use DateTimeInterface;
use Psr\Log\LogLevel;

/**
 * Interface for log handlers
 *
 * @since 2.3.0
 */
interface HandlerInterface
{
    /**
     * Handle a log entry
     *
     * @param LogLevel::*  $level
     * @param array<mixed> $context
     */
    public function handle(DateTimeInterface $datetime, string $level, string $message, array $context): void;
}
