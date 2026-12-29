<?php

namespace Formwork\Log\Formatter;

use DateTimeInterface;
use Formwork\Log\Logger;

/**
 * Formats log entries as lines of text
 *
 * @since 2.3.0
 */
class TextFormatter extends AbstractFormatter implements ChannelAwareFormatterInterface
{
    public const string DATE_FORMAT = 'Y-m-d H:i:s.u';

    /**
     * @param bool $withContext Whether to include the context of the log entries
     */
    public function __construct(
        private readonly bool $withContext = true,
    ) {}

    /**
     * @inheritDoc
     */
    public function format(DateTimeInterface $dateTime, string $level, string $message, array $context, string $channel = Logger::DEFAULT_CHANNEL): string
    {
        return sprintf(
            '[%s] %s.%s: %s',
            $dateTime->format(self::DATE_FORMAT),
            $channel,
            strtoupper($level),
            rtrim(implode(' ', [
                $this->interpolate($message, $context, self::DATE_FORMAT),
                $this->formatContext($this->withContext ? $context : [], self::DATE_FORMAT),
            ])),
        );
    }

    /**
     * Format the context as JSON, or return an empty string if it is empty
     *
     * @param array<mixed> $context
     */
    protected function formatContext(array $context, string $dateFormat): string
    {
        if ($context === []) {
            return '';
        }

        return (string) json_encode(
            $this->normalize($context, $dateFormat),
            JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }
}
