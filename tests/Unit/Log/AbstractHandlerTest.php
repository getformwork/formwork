<?php

namespace Formwork\Tests\Unit\Log;

use DateTimeImmutable;
use Formwork\Log\Formatter\JsonFormatter;
use Formwork\Log\Handler\AbstractHandler;
use Formwork\Log\Logger;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Log\Fixtures\ExposedHandlerFixture;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LogLevel;

#[CoversClass(AbstractHandler::class)]
final class AbstractHandlerTest extends TestCase
{
    public function testDebugIsTheDefaultLevelAndAcceptsEverything(): void
    {
        $exposedHandler = new ExposedHandlerFixture(new JsonFormatter());

        foreach (array_keys(Logger::LOG_LEVELS) as $level) {
            $this->assertTrue($exposedHandler->accepts($level), $level);
        }
    }

    public function testHandlerWithoutChannelsAcceptsEveryChannel(): void
    {
        $exposedHandler = new ExposedHandlerFixture(new JsonFormatter());

        $this->assertTrue($exposedHandler->acceptsChannel('panel'));
        $this->assertTrue($exposedHandler->acceptsChannel('cache'));
    }

    public function testHandlerWithChannelsAcceptsOnlyThoseChannels(): void
    {
        $exposedHandler = new ExposedHandlerFixture(new JsonFormatter(), channels: ['panel']);

        $this->assertTrue($exposedHandler->acceptsChannel('panel'));
        $this->assertFalse($exposedHandler->acceptsChannel('cache'));
    }

    /**
     * @param list<string> $accepted
     */
    #[DataProvider('thresholdProvider')]
    public function testOnlyRecordsAtLeastAsSevereAsTheThresholdAreAccepted(string $threshold, array $accepted): void
    {
        $exposedHandler = new ExposedHandlerFixture(new JsonFormatter(), $this->unchecked($threshold));

        $actual = array_values(array_filter(
            array_keys(Logger::LOG_LEVELS),
            $exposedHandler->accepts(...),
        ));

        $this->assertSame($accepted, $actual);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function thresholdProvider(): iterable
    {
        yield 'emergency' => [LogLevel::EMERGENCY, ['emergency']];
        yield 'alert' => [LogLevel::ALERT, ['emergency', 'alert']];
        yield 'critical' => [LogLevel::CRITICAL, ['emergency', 'alert', 'critical']];
        yield 'error' => [LogLevel::ERROR, ['emergency', 'alert', 'critical', 'error']];
        yield 'warning' => [LogLevel::WARNING, ['emergency', 'alert', 'critical', 'error', 'warning']];
        yield 'notice' => [LogLevel::NOTICE, ['emergency', 'alert', 'critical', 'error', 'warning', 'notice']];
        yield 'info' => [LogLevel::INFO, ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info']];
        yield 'debug' => [LogLevel::DEBUG, ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug']];
    }

    public function testInvalidThresholdsAreRejected(): void
    {
        $invalidArgumentException = $this->captureException(InvalidArgumentException::class, fn() => new ExposedHandlerFixture(new JsonFormatter(), $this->unchecked('verbose')));

        $this->assertSame('Invalid log level: "verbose"', $invalidArgumentException->getMessage());
    }

    public function testInvalidRecordLevelsAreRejected(): void
    {
        $exposedHandler = new ExposedHandlerFixture(new JsonFormatter());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid log level: "verbose"');
        $exposedHandler->accepts('verbose');
    }

    public function testHandleUsesTheThreshold(): void
    {
        $exposedHandler = new ExposedHandlerFixture(new JsonFormatter(), LogLevel::ERROR);

        $exposedHandler->handle(new DateTimeImmutable(), 'debug', 'ignored', []);
        $exposedHandler->handle(new DateTimeImmutable(), 'error', 'kept', []);
        $exposedHandler->handle(new DateTimeImmutable(), 'alert', 'kept', []);

        $this->assertSame(['error', 'alert'], $exposedHandler->handled);
    }
}
