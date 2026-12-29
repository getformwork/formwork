<?php

namespace Formwork\Log;

use DateTimeImmutable;
use Formwork\Log\Handler\ChannelAwareHandlerInterface;
use Formwork\Log\Handler\HandlerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Stringable;

/**
 * Records messages and errors to the configured log handlers
 *
 * @since 2.3.0
 */
class Logger extends AbstractLogger implements LoggerInterface
{
    public const string DEFAULT_CHANNEL = 'default';

    public const array LOG_LEVELS = [
        LogLevel::EMERGENCY => 0,
        LogLevel::ALERT     => 1,
        LogLevel::CRITICAL  => 2,
        LogLevel::ERROR     => 3,
        LogLevel::WARNING   => 4,
        LogLevel::NOTICE    => 5,
        LogLevel::INFO      => 6,
        LogLevel::DEBUG     => 7,
    ];

    /**
     * @var array<HandlerInterface>
     */
    private array $handlers = [];

    /**
     * @param non-empty-string $channel
     *
     * @since 2.4.0
     */
    public function __construct(
        private readonly string $channel = self::DEFAULT_CHANNEL,
    ) {}

    /**
     * Get the channel name of the logger
     *
     * @since 2.4.0
     */
    public function channel(): string
    {
        return $this->channel;
    }

    /**
     * Add a log handler
     */
    public function addHandler(HandlerInterface $handler): void
    {
        $this->handlers[] = $handler;
    }

    /**
     * Log a message with an arbitrary level
     *
     * @param LogLevel::* $level
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($level)) {
            throw new InvalidArgumentException('Invalid log level: not a string');
        }

        // @phpstan-ignore isset.offset
        if (!isset(self::LOG_LEVELS[$level])) {
            throw new InvalidArgumentException(sprintf('Invalid log level: "%s"', $level));
        }

        $dateTime = new DateTimeImmutable(sprintf('@%.6F', microtime(true)));

        foreach ($this->handlers as $handler) {
            if ($handler instanceof ChannelAwareHandlerInterface) {
                $handler->handle($dateTime, (string) $level, (string) $message, $context, $this->channel);
            } else {
                $handler->handle($dateTime, (string) $level, (string) $message, $context);
            }
        }
    }
}
