<?php

namespace Formwork\Log\Handler;

use Formwork\Log\Formatter\FormatterInterface;
use Formwork\Log\Formatter\TextFormatter;
use Psr\Log\LogLevel;

/**
 * Handler writing the log to the standard error
 *
 * @inheritDoc
 *
 * @since 2.3.0
 */
class StderrHandler extends FileHandler
{
    public function __construct(
        FormatterInterface $formatter = new TextFormatter(),
        string $level = LogLevel::DEBUG,
        array $channels = [],
    ) {
        parent::__construct('php://stderr', $formatter, $level, $channels);
    }
}
