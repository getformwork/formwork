<?php

namespace Formwork\Tests\Unit\Log\Fixtures;

use DateTimeInterface;
use Formwork\Log\Handler\ChannelAwareHandlerInterface;
use Formwork\Log\Logger;

final class RecordingHandlerFixture implements ChannelAwareHandlerInterface
{
    /**
     * @var list<array{DateTimeInterface, string, string, array<string, mixed>, string}>
     */
    public array $records = [];

    public function handle(DateTimeInterface $dateTime, string $level, string $message, array $context, string $channel = Logger::DEFAULT_CHANNEL): void
    {
        $this->records[] = [$dateTime, $level, $message, $context, $channel];
    }
}
