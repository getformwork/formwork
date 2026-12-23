<?php

namespace Formwork\Tests\Unit\Panel\Notifications;

use Formwork\Http\Session\MessageType;
use Formwork\Panel\Notifications\Notification;
use Formwork\Panel\Notifications\NotificationCollection;
use Formwork\Parsers\Json;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use ValueError;

#[CoversClass(Notification::class)]
#[CoversClass(NotificationCollection::class)]
final class NotificationTest extends TestCase
{
    public function testPropertiesAreExposed(): void
    {
        $notification = new Notification('foo', MessageType::Warning, 1000);

        $this->assertSame('foo', $notification->text());
        $this->assertSame(MessageType::Warning, $notification->type());
        $this->assertSame(1000, $notification->interval());
    }

    public function testOptionalPropertiesHaveDefaults(): void
    {
        $notification = new Notification('foo');

        $this->assertSame(MessageType::Info, $notification->type());
        $this->assertSame(Notification::DEFAULT_INTERVAL, $notification->interval());
    }

    public function testSerializationRoundTripIsStable(): void
    {
        $data = ['text' => 'foo', 'type' => 'success', 'interval' => 1000];

        $this->assertSame($data, Notification::fromArray($data)->toArray());
    }

    public function testFromArrayUsesTheDefaults(): void
    {
        $this->assertSame(['text' => 'foo', 'type' => 'info', 'interval' => Notification::DEFAULT_INTERVAL], Notification::fromArray(['text' => 'foo'])->toArray());
    }

    public function testFromArrayRejectsInvalidTypes(): void
    {
        $this->expectException(ValueError::class);

        Notification::fromArray(['text' => 'foo', 'type' => 'bar']);
    }

    public function testJsonEncodingMatchesTheArray(): void
    {
        $notification = new Notification('foo', MessageType::Error);

        $this->assertSame(Json::encode($notification->toArray()), json_encode($notification));
    }

    public function testCollectionSerializationRoundTripIsStable(): void
    {
        $data = [
            ['text' => 'foo', 'type' => 'success', 'interval' => 1000],
            ['text' => 'bar', 'type' => 'error', 'interval' => 2000],
        ];

        $notificationCollection = NotificationCollection::fromArray($data);

        $this->assertSame($data, $notificationCollection->toArray());
        $this->assertSame('bar', $notificationCollection->at(1)?->text());
    }

    public function testEmptyCollectionCanBeCreated(): void
    {
        $this->assertCount(0, NotificationCollection::fromArray([]));
        $this->assertSame([], NotificationCollection::fromArray([])->toArray());
    }
}
