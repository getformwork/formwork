<?php

namespace Formwork\Tests\Unit\Commands;

use Formwork\App;
use Formwork\Commands\ServeCommand;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Commands\Fixtures\AnsweringConsoleFixture;
use Formwork\Tests\UsesApplication;
use League\CLImate\Util\Writer\Buffer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

#[CoversClass(ServeCommand::class)]
#[UsesApplication]
final class ServeCommandTest extends TestCase
{
    use ProvidesCommandAssertions;

    private ServeCommand $command;

    private Buffer $buffer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buffer = new Buffer();

        $this->command = new ServeCommand(App::instance(), $this->bufferedConsole($this->buffer));
    }

    /**
     * @param list<string> $arguments
     * @param list<string> $expectations
     */
    #[DataProvider('commandResultProvider')]
    public function testCommandExitsWithTheExpectedResult(array $arguments, int $exitCode, array $expectations): void
    {
        $this->assertCommand(ServeCommand::class, $arguments, $exitCode, $expectations);
    }

    /**
     * @return iterable<string, array{list<string>, int, list<string>}>
     */
    public static function commandResultProvider(): iterable
    {
        yield 'help' => [['--help'], 0, ['--host', '--port', '--retry']];
        yield 'help with the host without a value' => [['--host', '--help'], 0, ['--host', '--port', '--retry']];

        foreach (['with a space' => 'not a host', 'with a scheme' => 'http://localhost', 'with a port' => 'localhost:8000', 'with a path' => 'localhost/path'] as $name => $host) {
            yield "invalid host {$name}" => [['--host=' . $host], 1, ['failed to listen on invalid host']];
        }
    }

    public function testServerFailuresAreReported(): void
    {
        // The PHP Development Server cannot listen on an address of another network, so it stops at once
        $this->assertSame(1, ($this->command)(['vendor/bin/formwork serve', '--host=192.0.2.1', '--port=8123']));

        $this->assertStringContainsString('Server failed to listen on 192.0.2.1:8123', $this->buffer->get());
    }

    public function testTheNextPortIsTriedWhenTheFirstOneIsInUse(): void
    {
        $this->failToListen($this->command, retryAttempts: 1);

        // The PHP Development Server stops at once also on the next port, as the address is of another network
        $this->assertStringContainsString('Server failed to listen on 192.0.2.1:8124', $this->buffer->get());
        $this->assertStringNotContainsString('Enter another port', $this->buffer->get());
    }

    public function testAnotherPortIsAskedWhenThereAreNoAttemptsLeft(): void
    {
        $command = new ServeCommand(App::instance(), $this->bufferedConsole($this->buffer, new AnsweringConsoleFixture(['not a port', '8200'])));

        $this->failToListen($command, retryAttempts: 0);

        $this->assertStringContainsString('Server failed to listen on port 8123', $this->buffer->get());
        $this->assertSame(2, substr_count($this->buffer->get(), 'Enter another port'));
        $this->assertStringContainsString('Server failed to listen on 192.0.2.1:8200', $this->buffer->get());
    }

    /**
     * @param list<mixed> $arguments
     */
    #[DataProvider('helperProvider')]
    public function testHelpersReturnTheExpectedValues(string $method, array $arguments, mixed $expected): void
    {
        $this->assertSame($expected, new ReflectionMethod($this->command, $method)->invoke($this->command, ...$arguments));
    }

    /**
     * @return iterable<string, array{string, list<mixed>, mixed}>
     */
    public static function helperProvider(): iterable
    {
        foreach (['localhost' => true, '127.0.0.1' => true, '0.0.0.0' => true, '::1' => true, '::' => true, 'example.test' => true, '' => false, 'local host' => false, 'http://localhost' => false] as $host => $valid) {
            yield "validity of the host '{$host}'" => ['isValidHost', [$host], $valid];
        }

        foreach (['localhost' => 'localhost', '192.168.0.10' => '192.168.0.10', '::1' => '[::1]', '::' => '[::]', '2001:db8::1' => '[2001:db8::1]'] as $host => $formatted) {
            yield "binding of the host '{$host}'" => ['formatHost', [$host], $formatted];
        }

        foreach ([[0.0005, '500 μs'], [0.25, '250 ms'], [1.5, '1.5 s'], [42.0, '42 s'], [60.0, '60 s'], [125.0, '2 m 5 s']] as [$seconds, $formatted]) {
            yield "time of {$seconds} seconds" => ['formatTime', [$seconds], $formatted];
        }

        foreach ([200 => 'blue', 299 => 'blue', 302 => 'green', 404 => 'yellow', 500 => 'red', 599 => 'red'] as $status => $color) {
            yield "color of the status {$status}" => ['colorStatus', [$status], "<{$color}>{$status}</{$color}>"];
        }

        yield 'message with an IPv4 address' => ['splitMessage', ['127.0.0.1:50000 [200]: GET /index.php'], ['127.0.0.1', '50000', '[200]: GET /index.php']];
        yield 'message with an IPv6 address' => ['splitMessage', ['[::1]:50000 Accepted'], ['[::1]', '50000', 'Accepted']];
        yield 'error with a host and a port' => ['splitMessage', ['PHP Warning:  Unable to connect to localhost:80 (Connection refused)'], []];
        yield 'unknown message' => ['splitMessage', ['something unexpected'], []];
    }

    /**
     * @param list<mixed> $arguments
     */
    #[DataProvider('unexpectedValueProvider')]
    public function testUnexpectedValuesAreRejected(string $method, array $arguments): void
    {
        $this->expectException(UnexpectedValueException::class);

        new ReflectionMethod($this->command, $method)->invoke($this->command, ...$arguments);
    }

    /**
     * @return iterable<string, array{string, list<mixed>}>
     */
    public static function unexpectedValueProvider(): iterable
    {
        yield 'status code' => ['colorStatus', [600]];
        yield 'type of raw line' => ['outputRawLine', ['other', 'line']];
    }

    /**
     * @param list<string> $lines
     */
    #[DataProvider('serverOutputProvider')]
    public function testServerOutputIsFormattedByType(string $stream, array $lines, string $expected): void
    {
        new ReflectionProperty($this->command, 'startTime')->setValue($this->command, microtime(true));
        new ReflectionMethod($this->command, 'handleOutput')->invoke($this->command, $stream, $lines);

        $this->assertStringContainsString($expected, $this->buffer->get());
        $this->assertSame($expected === '', $this->buffer->get() === '');
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function serverOutputProvider(): iterable
    {
        $time = '[Thu Jan  1 00:00:00 2026] ';

        yield 'empty lines are skipped' => ['out', ['', ''], ''];
        yield 'lines without a timestamp are printed raw' => ['out', ['plain output'], 'plain output'];
        yield 'error lines without a timestamp are printed raw' => ['err', ['plain error'], 'plain error'];
        yield 'messages of unknown format are printed raw' => ['err', ["{$time}Something unexpected"], "{$time}Something unexpected"];
        yield 'closed requests without a status are logged' => ['err', ["{$time}127.0.0.1:50000 Accepted", "{$time}127.0.0.1:50000 Invalid request", "{$time}127.0.0.1:50000 Closing"], 'Invalid request'];
        yield 'closed requests are logged' => ['err', ["{$time}127.0.0.1:50000 Accepted", "{$time}127.0.0.1:50000 [200]: GET /page", "{$time}127.0.0.1:50000 Closing"], 'GET /page'];

        foreach (['Accepted', 'Closing', 'Development Server (', 'Failed to listen on'] as $text) {
            yield "requests containing '{$text}' are logged" => ['err', ["{$time}127.0.0.1:50000 Accepted", "{$time}127.0.0.1:50000 [200]: GET /{$text}", "{$time}127.0.0.1:50000 Closing"], 'GET /' . explode(' ', $text)[0]];
            yield "errors containing '{$text}' are printed raw" => ['err', ["{$time}PHP Warning:  {$text} in index.php on line 1"], "PHP Warning:  {$text} in index.php on line 1"];
        }

        yield 'errors containing a host and a port are printed raw' => ['err', ["{$time}PHP Warning:  Unable to connect to localhost:80 (Connection refused)"], 'Unable to connect to localhost:80'];
        yield 'startup message shows the address' => ['err', ["{$time}PHP 8.3.0 Development Server (http://[::1]:8123) started"], 'PHP runtime 8.3.0'];
    }

    public function testServersListeningOnAllInterfacesShowTheirRemoteAddresses(): void
    {
        new ReflectionProperty($this->command, 'host')->setValue($this->command, '0.0.0.0');
        new ReflectionProperty($this->command, 'startTime')->setValue($this->command, microtime(true));

        new ReflectionMethod($this->command, 'handleOutput')->invoke($this->command, 'err', ['[Thu Jan  1 00:00:00 2026] PHP 8.3.0 Development Server (http://0.0.0.0:8000) started']);

        $this->assertStringContainsString('Listening on http://0.0.0.0:8000/', $this->buffer->get());
        $this->assertStringContainsString('Press CTRL+C to stop', $this->buffer->get());

        $remoteAddresses = new ReflectionMethod($this->command, 'getLocalNetworkIps')->invoke($this->command);
        $this->assertIsArray($remoteAddresses);

        foreach ($remoteAddresses as $remoteAddress) {
            $this->assertStringContainsString("Remote address: http://{$remoteAddress}:8000/", $this->buffer->get());
            $this->assertNotContains($remoteAddress, ['localhost', '127.0.0.1', '::1']);
        }
    }

    public function testClosedConnectionsWithoutARequestAreIgnored(): void
    {
        $time = '[Thu Jan  1 00:00:00 2026] ';

        new ReflectionMethod($this->command, 'handleOutput')->invoke($this->command, 'err', ["{$time}127.0.0.1:50001 Accepted", "{$time}127.0.0.1:50001 Closing"]);

        $this->assertSame('', $this->buffer->get());
    }

    public function testMinutesAreFormattedWithoutDeprecations(): void
    {
        $messages = [];
        set_error_handler(static function (int $severity, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        });

        try {
            $formatted = new ReflectionMethod($this->command, 'formatTime')->invoke($this->command, 125.7);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $messages);
        $this->assertSame('2 m 6 s', $formatted);
    }

    /**
     * Handle the output of a server which cannot listen on the port 8123 because it is in use
     */
    private function failToListen(ServeCommand $serveCommand, int $retryAttempts): void
    {
        foreach (['host' => '192.0.2.1', 'port' => 8123, 'retryAttempts' => $retryAttempts, 'process' => new Process(['php'])] as $name => $value) {
            new ReflectionProperty($serveCommand, $name)->setValue($serveCommand, $value);
        }

        new ReflectionMethod($serveCommand, 'handleOutput')->invoke($serveCommand, 'err', ['[Thu Jan  1 00:00:00 2026] Failed to listen on 192.0.2.1:8123 (reason: Address already in use)', '']);
    }
}
