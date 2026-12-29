<?php

namespace Formwork\Tests\Unit\Debug;

use ErrorException;
use Exception;
use Formwork\App;
use Formwork\Debug\Debug;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(Debug::class)]
#[UsesApplication]
final class DebugTraceTest extends TestCase
{
    public function testTracesBeginWithTheOriginOfTheException(): void
    {
        $exception = new Exception('origin');

        $trace = Debug::trace($exception);

        $this->assertSame(['file' => $exception->getFile(), 'line' => $exception->getLine()], $trace[0]);
        $this->assertSame($exception->getTrace(), array_slice($trace, 1));
    }

    public function testErrorsWhoseFirstFrameIsTheOriginAreNotDuplicated(): void
    {
        $frames = [
            ['file' => 'origin.php', 'line' => 10, 'function' => 'strlen'],
            ['file' => 'caller.php', 'line' => 3, 'function' => 'run'],
        ];

        $errorException = new ErrorException('warning', 0, E_WARNING, 'origin.php', 10);
        new ReflectionProperty(Exception::class, 'trace')->setValue($errorException, $frames);

        $this->assertSame($frames, Debug::trace($errorException));
    }

    public function testTracesOfErrorsBeginWithTheirOriginInsteadOfTheErrorHandler(): void
    {
        // Errors are converted to exceptions by the error handler of the application
        $displayErrors = ini_get('display_errors');
        $errorReporting = error_reporting(E_ALL);
        new ReflectionMethod(App::class, 'loadErrorHandler')->invoke(App::instance());

        try {
            $errorException = $this->captureException(ErrorException::class, static fn(): bool => trigger_error('Warning', E_USER_WARNING));
        } finally {
            restore_error_handler();
            error_reporting($errorReporting);
            ini_set('display_errors', (string) $displayErrors);
        }

        $trace = Debug::trace($errorException);

        // The frame of the error handler is removed, so the trace begins with the function that raised the error, which is not repeated
        $this->assertSame(array_slice($errorException->getTrace(), 1), $trace);
        $this->assertSame([$errorException->getFile(), $errorException->getLine()], [$trace[0]['file'] ?? null, $trace[0]['line'] ?? null]);
    }
}
