<?php

namespace Formwork\Panel\Notifications;

use Formwork\Collections\AbstractCollection;
use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Utils\Arr;

/**
 * @extends AbstractCollection<Notification>
 *
 * @since 2.5.0
 */
class NotificationCollection extends AbstractCollection implements ArraySerializable
{
    protected ?string $dataType = Notification::class;

    /**
     * @return list<array{text: string, type: string, interval: int}>
     */
    public function toArray(): array
    {
        return array_values(Arr::map($this->data, fn(Notification $notification) => $notification->toArray()));
    }

    /**
     * @param list<array{text: string, type?: string, interval?: int}> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Arr::map($data, fn(array $notification) => Notification::fromArray($notification)));
    }
}
