<?php

namespace Formwork\Commands;

use DateTimeImmutable;
use Formwork\App;
use Formwork\Utils\Constraint;
use League\CLImate\CLImate;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

/**
 * Runs the development server from the command line
 */
final class ServeCommand implements CommandInterface
{
    /**
     * @var list<string> List of loopback hosts
     */
    private const array LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '::1'];

    /**
     * @var list<string> List of wildcard hosts
     */
    private const array WILDCARD_HOSTS = ['0.0.0.0', '::'];

    /**
     * Host to bind the server to
     */
    private string $host = 'localhost';

    /**
     * Port to bind the server to
     */
    private int $port = 8000;

    /**
     * Number of retry attempts left to restart the server on the next port
     */
    private int $retryAttempts = 10;

    /**
     * Current request data for the server process
     *
     * @var array<string, array{time: float, info?: ?string}>
     */
    private array $requestData;

    /**
     * PHP process
     */
    private Process $process;

    /**
     * Server start time
     */
    private float $startTime;

    /**
     * Exit code of the command, set when the server fails
     */
    private int $exitCode = 0;

    public function __construct(
        private readonly App $app,
        private readonly CLImate $climate = new CLImate(),
    ) {
        // Fix clear command for terminals that don't clear the scrollback buffer with the default clear command
        $this->climate->style->addCommand('clear', "\033[H\033[2J\033[3J");
    }

    public function __invoke(?array $argv = null): int
    {
        $argv ??= $_SERVER['argv'] ?? [];

        $this->climate->description(sprintf('<bold>Formwork <cyan>%s</cyan></bold> Development Server', App::VERSION));

        $this->climate->arguments->add([
            'host' => [
                'longPrefix'   => 'host',
                'description'  => 'Host to bind the server to (if the value is omitted, the server will bind to all interfaces)',
                'defaultValue' => $this->host,
            ],
            'port' => [
                'longPrefix'   => 'port',
                'description'  => 'Port to bind the server to',
                'defaultValue' => $this->port,
                'castTo'       => 'int',
            ],
            'retry' => [
                'longPrefix'   => 'retry',
                'description'  => 'Number of retry attempts to bind the server to the next port if the specified one is not available',
                'defaultValue' => $this->retryAttempts,
                'castTo'       => 'int',
            ],
            'help' => [
                'prefix'      => 'h',
                'longPrefix'  => 'help',
                'description' => 'Show this help screen',
                'noValue'     => true,
            ],
        ]);

        // --host without a value binds to all interfaces
        foreach (array_keys($argv, '--host', true) as $key) {
            $argv[$key] = '--host=0.0.0.0';
        }

        $this->climate->arguments->parse($argv);

        if ($this->climate->arguments->get('help')) {
            $this->climate->usage($argv);
            return 0;
        }

        /** @var string */
        $host = $this->climate->arguments->get('host');

        if (!$this->isValidHost($host)) {
            $this->climate->to('error')->out(sprintf('<bold>Formwork <cyan>%s</cyan></bold> Server <red>failed to listen on invalid host <bold>%s</bold></red>', App::VERSION, $host));
            return 1;
        }

        /** @var int */
        $port = $this->climate->arguments->get('port');

        /** @var int */
        $retryAttempts = $this->climate->arguments->get('retry');

        [$this->host, $this->port, $this->retryAttempts] = [$host, $port, $retryAttempts];

        $this->start();

        return $this->exitCode;
    }

    /**
     * Start the server
     */
    private function start(): void
    {
        $this->startTime = microtime(true);

        if (($php = new PhpExecutableFinder()->find()) === false) {
            throw new RuntimeException('Cannot find the PHP executable');
        }

        $this->process = new Process([
            $php,
            '-S',
            "{$this->formatHost($this->host)}:{$this->port}",
            $this->app->systemPath() . '/server.php',
        ], $this->app->rootPath(), null, null, 0);

        $this->process->run(function ($type, $buffer): void {
            $this->handleOutput($type, explode("\n", $buffer));
        });
    }

    /**
     * Handle server output
     *
     * @param 'err'|'out'  $type
     * @param list<string> $lines
     */
    private function handleOutput(string $type, array $lines): void
    {
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }

            if (!preg_match('/^\[([^[\]]+)\] (.+)$/', $line, $matches, PREG_UNMATCHED_AS_NULL)) {
                $this->outputRawLine($type, $line);
                continue;
            }

            [, $date, $message] = $matches;

            if (str_starts_with($message, 'Failed to listen on ')) {
                // The process has stopped, so there is nothing else to read
                $this->handleListenFailure($message);
                return;
            }

            if (preg_match('/^PHP \S+ Development Server \(/', $message)) {
                $this->outputServerInfo($message);
                continue;
            }

            // The whole text after the client is compared, as routes and PHP errors may contain the same words
            match ($this->splitMessage($message)[2] ?? null) {
                'Accepted' => $this->handleAcceptedConnection($message),
                'Closing'  => $this->handleClosedConnection($message, new DateTimeImmutable($date)),
                default    => $this->handleRequest($type, $line, $message),
            };
        }
    }

    /**
     * Output the version and the addresses of the server when it is ready
     */
    private function outputServerInfo(string $message): void
    {
        $this->climate->clear();
        $this->climate->br();
        $this->climate->out(sprintf('<bold>Formwork <cyan>%s</cyan></bold> Server <dark_gray>ready in %s</dark_gray>', App::VERSION, $this->formatTime(microtime(true) - $this->startTime)));
        $this->climate->br();
        $this->climate->out(sprintf('PHP runtime <bold>%s</bold>', preg_replace('/^PHP (\d+\.\d+\.\d+[^ ]*) Development Server.+/', '$1', $message)));
        $this->climate->br();
        $this->climate->out(sprintf('➜ Listening on <cyan>http://%s:<bold>%s</bold>/</cyan>', $this->formatHost($this->host), $this->port));
        $this->climate->br();

        if (in_array($this->host, self::WILDCARD_HOSTS, true)) {
            foreach ($this->getLocalNetworkIps() as $localNetworkIp) {
                $this->climate->out(sprintf('➜ Remote address: <cyan>http://%s:<bold>%s</bold>/</cyan>', $this->formatHost($localNetworkIp), $this->port));
                $this->climate->br();
            }
        }

        $this->climate->out('<dark_gray>Press <bold>CTRL+C</bold> to stop</dark_gray>');
        $this->climate->br();
    }

    /**
     * Keep the time when a connection has been accepted
     */
    private function handleAcceptedConnection(string $message): void
    {
        $this->requestData[$this->requestPort($message)] = ['time' => microtime(true)];
    }

    /**
     * Keep the information about a request until its connection is closed
     *
     * @param 'err'|'out' $type
     */
    private function handleRequest(string $type, string $line, string $message): void
    {
        if (($data = $this->splitMessage($message)) === []) {
            // Unknown message format
            $this->outputRawLine($type, $line);
            return;
        }

        $this->requestData[$data[1] ?? '']['info'] = $data[2];
    }

    /**
     * Log the request of a closed connection
     */
    private function handleClosedConnection(string $message, DateTimeImmutable $date): void
    {
        $closingTime = microtime(true);
        $requestPort = $this->requestPort($message);

        // Connections closed without a request (e.g. browser preconnections) have nothing to log
        if (!isset($this->requestData[$requestPort]['info'])) {
            unset($this->requestData[$requestPort]);
            return;
        }

        if (!preg_match(
            '/^(?:\[(?<status>\d{3})\]: (?<method>[A-Z]+) (?<uri>[^ ]+)(?: -(?<description> .+))?|(?<message>.+))/',
            $this->requestData[$requestPort]['info'],
            $info,
            PREG_UNMATCHED_AS_NULL,
        )) {
            throw new UnexpectedValueException('Unexpected PHP Development Server message format');
        }

        $this->climate->out(sprintf(
            '<light_gray>%s</light_gray> %s <dark_gray>~%s</dark_gray>',
            $date->format('Y-m-d H:i:s'),
            $info['method']
                ? sprintf('%s <bold>%s</bold> %s%s', $this->colorStatus((int) $info['status']), $info['method'], $info['uri'], $info['description'])
                : $info['message'],
            $this->formatTime($closingTime - $this->requestData[$requestPort]['time']),
        ));
    }

    /**
     * Try the next port, or ask for another one, if the port is already in use; otherwise report the failure
     */
    private function handleListenFailure(string $message): void
    {
        $this->process->stop(0);

        if (!str_contains($message, 'Address already in use')) {
            $this->climate->to('error')->out(sprintf('<bold>Formwork <cyan>%s</cyan></bold> Server <red>%s</red>', App::VERSION, lcfirst($message)));
            $this->exitCode = 1;
            return;
        }

        $this->port = $this->retryAttempts-- > 0 ? $this->port + 1 : $this->askPort();

        $this->start();
    }

    /**
     * Ask for another port when the ones already tried are in use
     */
    private function askPort(): int
    {
        $this->climate->clear();
        $this->climate->br();
        $this->climate->to('error')->out(sprintf('<bold>Formwork <cyan>%s</cyan></bold> Server <red>failed to listen on port <bold>%d</bold></red>', App::VERSION, $this->port));
        $this->climate->br();
        $this->climate->out('<dark_gray>Press <bold>CTRL+C</bold> to quit</dark_gray>');
        $this->climate->br();

        $input = $this->climate->input('➜ Enter another port:');
        $input->accept(fn(string $response) => ctype_digit($response));

        $port = (int) $input->prompt();

        $this->climate->clear();

        return $port;
    }

    /**
     * Get the port of the client from a message, which identifies its connection
     */
    private function requestPort(string $message): string
    {
        return $this->splitMessage($message)[1] ?? '';
    }

    /**
     * Split a request message into the host and the port of the client and the text after them
     *
     * @return list<?string>
     */
    private function splitMessage(string $message): array
    {
        preg_match('/^(\S+):(\d+) (.+)$/', $message, $matches, PREG_UNMATCHED_AS_NULL);
        array_shift($matches);
        return $matches;
    }

    /**
     * Colorize a status code
     */
    private function colorStatus(int $status): string
    {
        if ($status <= 299) {
            return "<blue>{$status}</blue>";
        }
        if ($status <= 399) {
            return "<green>{$status}</green>";
        }
        if ($status <= 499) {
            return "<yellow>{$status}</yellow>";
        }
        if ($status <= 599) {
            return "<red>{$status}</red>";
        }

        throw new UnexpectedValueException(sprintf('Unexpected status code %d', $status));
    }

    /**
     * Check if a host is a valid IP address or hostname
     */
    private function isValidHost(string $host): bool
    {
        return Constraint::isIp($host) || Constraint::isHostname($host);
    }

    /**
     * Format a host for display and binding
     */
    private function formatHost(string $host): string
    {
        if (Constraint::isIpv6($host)) {
            return "[{$host}]";
        }
        return $host;
    }

    /**
     * Format a time interval
     */
    private function formatTime(float $dt): string
    {
        if ($dt > 60) {
            $seconds = (int) round($dt);
            $m = intdiv($seconds, 60); // minutes
            $s = $seconds % 60; // seconds
            return "{$m} m {$s} s";
        }

        if ($dt > 1) {
            return round($dt, 1) . ' s'; // seconds
        }

        if ($dt > 1e-3) {
            return round($dt * 1e3) . ' ms'; // milliseconds
        }

        return round($dt * 1e6) . ' μs'; // microseconds
    }

    /**
     * Output a raw line without processing
     *
     * @param 'err'|'out' $type
     */
    private function outputRawLine(string $type, string $line): void
    {
        switch ($type) {
            case 'out':
                $this->climate->to('out')->out($line);
                break;

            case 'err':
                $this->climate->to('error')->error($line);
                break;

            default:
                throw new UnexpectedValueException(sprintf('Unexpected output type "%s"', $type));
        }
    }

    /**
     * Get the local network IP addresses, excluding loopback interfaces
     *
     * @return list<string>
     */
    private function getLocalNetworkIps(): array
    {
        if (!function_exists('net_get_interfaces')) {
            $this->climate->to('error')->out('<yellow>Cannot get local network IP addresses: function net_get_interfaces() is not available</yellow>');
            $this->climate->br();
            return [];
        }

        if (($interfaces = net_get_interfaces()) === false) {
            return [];
        }

        $localNetworkIps = [];

        foreach ($interfaces as $interface) {
            if (!isset($interface['unicast'])) {
                continue;
            }
            foreach ($interface['unicast'] as $data) {
                if (
                    $data['family'] === AF_INET // IPv4 addresses only
                    && !in_array($data['address'], self::LOOPBACK_HOSTS, true) // Exclude loopback address
                ) {
                    $localNetworkIps[] = $data['address'];
                }
            }
        }

        return $localNetworkIps;
    }
}
