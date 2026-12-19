<?php

namespace Formwork\Panel\Notifications;

use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Http\Session\MessageType;
use JsonSerializable;

/**
 * Notification shown by the panel, from a message of the session
 *
 * @since 2.5.0
 */
class Notification implements ArraySerializable, JsonSerializable
{
    /**
     * Default time in milliseconds the notification is shown for
     */
    public const int DEFAULT_INTERVAL = 5000;

    public function __construct(
        protected string $text,
        protected MessageType $type = MessageType::Info,
        protected int $interval = self::DEFAULT_INTERVAL,
    ) {}

    /**
     * Get the text of the notification
     */
    public function text(): string
    {
        return $this->text;
    }

    /**
     * Get the type of the notification
     */
    public function type(): MessageType
    {
        return $this->type;
    }

    /**
     * Get the time in milliseconds the notification is shown for
     */
    public function interval(): int
    {
        return $this->interval;
    }

    /**
     * @return array{text: string, type: string, interval: int}
     */
    public function toArray(): array
    {
        return [
            'text'     => $this->text,
            'type'     => $this->type->value,
            'interval' => $this->interval,
        ];
    }

    /**
     * @return array{text: string, type: string, interval: int}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param array{text: string, type?: string, interval?: int} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['text'], MessageType::from($data['type'] ?? MessageType::Info->value), $data['interval'] ?? self::DEFAULT_INTERVAL);
    }
}
