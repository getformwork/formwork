<?php

namespace Formwork\Http;

use Formwork\App;
use Formwork\Http\Exceptions\ConnectionException;
use Formwork\Http\Transport\HttpTransportInterface;
use Formwork\Http\Transport\StreamHttpTransport;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Sends HTTP requests to fetch and download remote content
 */
class Client
{
    /**
     * Default Formwork user agent
     */
    protected const string DEFAULT_USER_AGENT = 'PHP Formwork/' . App::VERSION;

    /**
     * Regex matching HTTP status line
     */
    protected const string STATUS_LINE_REGEX = '~^(HTTP/\d+(?:\.\d+)?)\s+(\d+)\s*(.*)$~i';

    /**
     * Client options
     *
     * @var array<string, mixed>
     */
    protected array $options = [];

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        array $options = [],
        protected readonly HttpTransportInterface $transport = new StreamHttpTransport(),
    ) {
        $this->options = Arr::extend($this->defaults(), $options);
    }

    /**
     * Fetch the content of a URI
     *
     * @param array<string, mixed> $options
     *
     * @throws ConnectionException If the connection fails
     * @throws RuntimeException    If the content cannot be read or decoded
     */
    public function fetch(string $uri, array $options = []): Response
    {
        $connection = $this->connect($uri, $options);

        try {
            $content = @stream_get_contents($connection['handle'], $connection['length'] ?? -1);

            if ($content === false) {
                throw new RuntimeException(sprintf('Cannot get stream contents from "%s"', $uri));
            }
        } finally {
            @fclose($connection['handle']);
        }

        $encoding = $connection['headers']['Content-Encoding'] ?? null;

        if ($content === '' || $encoding === 'identity') {
            $encoding = null;
        }

        if ($encoding === 'gzip' && extension_loaded('zlib')) {
            $content = @gzdecode($content);
            if ($content === false) {
                throw new RuntimeException(sprintf('Cannot decode gzipped contents from "%s"', $uri));
            }
        } elseif ($encoding !== null) {
            throw new RuntimeException(sprintf('Unsupported Content-Encoding "%s" from "%s"', $encoding, $uri));
        }

        return new Response($content, $this->responseStatus($connection['status']), $connection['headers']);
    }

    /**
     * Fetch the headers of a URI
     *
     * @param array<string, mixed> $options
     */
    public function fetchHeaders(string $uri, array $options = []): ResponseHeaders
    {
        $options += [
            'method' => 'HEAD',
        ];

        return $this->fetch($uri, $options)->headers();
    }

    /**
     * Download the content of a URI to a file
     *
     * @param array<string, mixed> $options
     *
     * @throws ConnectionException If the connection fails
     * @throws RuntimeException    If the download is not complete or the file cannot be written
     */
    public function download(string $uri, string $file, array $options = []): void
    {
        // The content is written as it is received, without decoding it
        $connection = $this->connect($uri, Arr::extend(['headers' => ['Accept-Encoding' => 'identity']], $options));

        try {
            if ($this->responseStatus($connection['status'])->type() !== ResponseStatusType::Successful) {
                throw new RuntimeException(sprintf('Cannot download "%s": the status is %d', $uri, $connection['status']));
            }

            $temporaryFile = FileSystem::createTemporaryFile(dirname($file));

            if (($destination = @fopen($temporaryFile, 'w')) === false) {
                throw new RuntimeException(sprintf('Cannot open temporary file "%s" for writing', $temporaryFile));
            }

            try {
                if (($bytesCopied = @stream_copy_to_stream($connection['handle'], $destination, $connection['length'] ?? -1)) === false) {
                    throw new RuntimeException(sprintf('Cannot copy stream contents from "%s" to temporary file "%s"', $uri, $temporaryFile));
                }

                if ($connection['length'] !== null && $bytesCopied !== $connection['length']) {
                    throw new RuntimeException(sprintf('Incomplete download from "%s": expected %d bytes, got %d', $uri, $connection['length'], $bytesCopied));
                }

                if (!@rename($temporaryFile, $file)) {
                    throw new RuntimeException(sprintf('Cannot move temporary file "%s" to destination "%s"', $temporaryFile, $file));
                }
            } finally {
                @fclose($destination);
                @unlink($temporaryFile);
            }
        } finally {
            @fclose($connection['handle']);
        }
    }

    /**
     * Get the default client options
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'version' => 1.1,
            'method'  => 'GET',
            'timeout' => -1,
            'headers' => [
                'User-Agent'      => ini_get('user_agent') ?: self::DEFAULT_USER_AGENT,
                'Accept-Encoding' => 'gzip', // Avoid potentially broken "deflate" responses
            ],
            'content'   => '',
            'redirects' => ['follow' => true, 'limit' => 5],
            'ssl'       => ['verify' => true, 'cabundle' => null],
        ];
    }

    /**
     * Connect to a URI and retrieve the status, the headers, the length and the stream handle
     *
     * @param array<string, mixed> $options
     *
     * @throws ConnectionException      If the connection fails
     * @throws RuntimeException         If the response has no valid headers
     * @throws UnexpectedValueException If a header comes before the HTTP status line
     *
     * @return array{status: int, headers: array<string, string>, length: int|null, handle: resource}
     */
    protected function connect(string $uri, array $options = []): array
    {
        if (!Constraint::isUri($uri)) {
            throw new InvalidArgumentException(sprintf('Cannot connect to "%s": invalid URI', $uri));
        }

        $options = Arr::extend($this->options, $options);

        $options['headers'] = $this->normalizeHeaders($options['headers']);

        // If no `Connection` header is given, we add an explicit `Connection: close`
        // for HTTP/1.1 requests. Otherwise, if the response has no `Content-Length`,
        // the request will hang until the timeout is reached
        if ((float) $options['version'] === 1.1 && !isset($options['headers']['Connection'])) {
            $options['headers']['Connection'] = 'close';
        }

        $response = $this->transport->open($uri, $this->createContextOptions($options));

        try {
            $splitResponse = $this->splitHTTPResponseHeader($response['headers']);

            $currentResponse = end($splitResponse);

            if ($currentResponse === false) {
                throw new RuntimeException(sprintf('Cannot get current response for "%s"', $uri));
            }
        } catch (RuntimeException|UnexpectedValueException $e) {
            @fclose($response['handle']);
            throw $e;
        }

        $length = $currentResponse['headers']['Content-Length'] ?? null;

        if (strtoupper((string) $options['method']) === 'HEAD') {
            $length = 0;
        }

        return [
            'status'  => $currentResponse['statusCode'],
            'headers' => $currentResponse['headers'],
            'length'  => $length !== null ? (int) $length : null,
            'handle'  => $response['handle'],
        ];
    }

    /**
     * Get the status of a response from its code. The unknown ones are equivalent to the first of their class (RFC 9110)
     */
    protected function responseStatus(int $code): ResponseStatus
    {
        return array_find(ResponseStatus::cases(), static fn(ResponseStatus $responseStatus): bool => $responseStatus->code() === $code)
            ?? ResponseStatus::fromCode(intdiv($code, 100) * 100);
    }

    /**
     * Create the options of the stream context
     *
     * @param array<string, mixed> $options
     *
     * @throws RuntimeException If the CA bundle is not readable
     *
     * @return array<string, array<string, mixed>>
     *
     * @since 2.4.0
     */
    protected function createContextOptions(array $options): array
    {
        $contextOptions = [
            'http' => [
                'protocol_version' => $options['version'],
                'method'           => $options['method'],
                'header'           => $this->compactHeaders($options['headers']),
                'content'          => $options['content'],
                'follow_location'  => $options['redirects']['follow'] ? 1 : 0,
                'max_redirects'    => $options['redirects']['limit'],
                'timeout'          => $options['timeout'],
                'ignore_errors'    => true,
            ],
            'ssl' => [
                'verify_peer'       => $options['ssl']['verify'],
                'verify_peer_name'  => $options['ssl']['verify'],
                'allow_self_signed' => false,
            ],
        ];

        if (($bundle = $options['ssl']['cabundle']) !== null) {
            if (!FileSystem::isReadable($bundle)) {
                throw new RuntimeException('The given CA bundle is not readable');
            }
            $key = FileSystem::isFile($bundle) ? 'cafile' : 'capath';
            $contextOptions['ssl'][$key] = $bundle;
        }

        return $contextOptions;
    }

    /**
     * Split the lines of an HTTP response header
     *
     * @param array<string> $lines
     *
     * @throws UnexpectedValueException If a header comes before the HTTP status line
     *
     * @return array<array{HTTPVersion: string, statusCode: int, reasonPhrase: string, headers: array<string, string>}>
     */
    protected function splitHTTPResponseHeader(array $lines): array
    {
        $i = -1;
        $result = [];
        foreach ($lines as $line) {
            if (preg_match(self::STATUS_LINE_REGEX, $line, $matches)) {
                $i++;
                $result[$i]['HTTPVersion'] = $matches[1];
                $result[$i]['statusCode'] = (int) $matches[2];
                $result[$i]['reasonPhrase'] = $matches[3];
                $result[$i]['headers'] = [];
            } elseif ($i < 0) {
                throw new UnexpectedValueException('Unexpected header field: headers must come after an HTTP status line');
            } else {
                $this->splitHeader($line, $result[$i]['headers']);
            }
        }
        return $result;
    }

    /**
     * Split the contents of a header into a target array
     *
     * @param array<string, string> $target
     */
    protected function splitHeader(string $header, array &$target): void
    {
        $parts = explode(':', $header, 2);
        $key = ucwords(strtolower(trim($parts[0])), '-');
        $value = isset($parts[1]) ? trim($parts[1]) : '';

        $target[$key] = $value;
    }

    /**
     * Normalize the case of header keys
     *
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    protected function normalizeHeaders(array $headers): array
    {
        $result = [];
        foreach ($headers as $key => $value) {
            $key = ucwords(strtolower($key), '-');
            $result[$key] = $value;
        }
        return $result;
    }

    /**
     * Compact an associative array of headers to an array of header lines
     *
     * @param array<string, list<string>|string> $headers
     *
     * @return list<string>
     */
    protected function compactHeaders(array $headers): array
    {
        $result = [];
        foreach ($headers as $key => $value) {
            $key = trim($key);
            if (is_array($value)) {
                foreach ($value as $v) {
                    $result[] = sprintf('%s: %s', $key, trim($v));
                }
            } else {
                $result[] = sprintf('%s: %s', $key, trim($value));
            }
        }
        return $result;
    }
}
