<?php

namespace Formwork\Http;

use Formwork\Http\Files\UploadedFile;
use Formwork\Http\Session\Session;
use Formwork\Utils\Constraint;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Gives access to the query, input, files and headers of a request
 */
class Request
{
    /**
     * Default ports for HTTP and HTTPS protocols
     *
     * @var array<string, int>
     */
    public const array DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    /**
     * List of IP addresses considered as localhost
     *
     * @var list<string>
     */
    protected const array LOCALHOST_IP_ADDRESSES = ['127.0.0.1', '::1'];

    /**
     * List of forwarded directives
     *
     * @var list<string>
     */
    protected const array FORWARDED_DIRECTIVES = ['for', 'host', 'proto', 'port'];

    /**
     * List of headers added by proxies when forwarding requests
     *
     * @var list<string>
     */
    protected const array FORWARDING_HEADERS = ['Forwarded', 'X-Forwarded-For', 'X-Forwarded-Host', 'X-Forwarded-Proto', 'X-Forwarded-Port', 'X-Real-Ip'];

    /**
     * Request input data. Corresponds to `$_POST`
     *
     * @var RequestData<array<string, string>>
     */
    protected RequestData $input;

    /**
     * Request query data. Corresponds to `$_GET`
     *
     * @var RequestData<array<string, string>>
     */
    protected RequestData $query;

    /**
     * Request cookies data. Corresponds to `$_COOKIE`
     *
     * @var RequestData<array<string, string>>
     */
    protected RequestData $cookies;

    /**
     * Request files data. Corresponds to a normalized version of `$_FILES`
     */
    protected FilesData $files;

    /**
     * Request server data. Corresponds to `$_SERVER`
     */
    protected ServerData $server;

    /**
     * Request headers data
     */
    protected HeadersData $headers;

    /**
     * Session associated with the request
     */
    protected Session $session;

    /**
     * List of trusted proxies
     *
     * @var list<string>
     */
    protected array $trustedProxies = [];

    /**
     * Forwarded directives
     *
     * @var array<array<string, string>>
     */
    protected array $forwardedDirectives;

    /**
     * Accepted MIME types with quality values
     *
     * @var array<string, float>
     */
    protected array $mimeTypes;

    /**
     * Accepted encodings with quality values
     *
     * @var array<string, float>
     */
    protected array $encodings;

    /**
     * Accepted languages with quality values
     *
     * @var array<string, float>
     */
    protected array $languages;

    /**
     * @param array<string, string>                             $input
     * @param array<string, string>                             $query
     * @param array<string, string>                             $cookies
     * @param array<string, array<string, list<string>|string>> $files
     * @param array<string, string>                             $server
     */
    public function __construct(array $input = [], array $query = [], array $cookies = [], array $files = [], array $server = [])
    {
        $this->initialize($input, $query, $cookies, $files, $server);
    }

    /**
     * Get the request method
     */
    public function method(): RequestMethod
    {
        return RequestMethod::from($this->server->get('REQUEST_METHOD', 'GET'));
    }

    /**
     * Get the request root relative to the current script location
     */
    public function root(): string
    {
        return '/' . ltrim((string) preg_replace('~[^/]+$~', '', $this->server->get('SCRIPT_NAME', '')), '/');
    }

    /**
     * Get the request base URI
     *
     * @return non-empty-string
     */
    public function baseUri(): string
    {
        $scheme = $this->isSecure() ? 'https' : 'http';

        $host = strtolower((string) $this->server->get('SERVER_NAME'));

        // Some servers have no name or use the placeholder `_`, and proxies hide the actual host
        if ($this->isFromTrustedProxy() || in_array($host, ['', '_'], true)) {
            try {
                $host = $this->host() ?? $host;
            } catch (UnexpectedValueException) {
                // Keep the name of the server if the host is invalid
            }
        }

        $port = $this->port();

        $defaultPort = self::DEFAULT_PORTS[$scheme];

        $path = Str::wrap($this->root(), '/');

        return $port !== $defaultPort
            ? sprintf('%s://%s:%d%s', $scheme, $host, $port, $path)
            : sprintf('%s://%s%s', $scheme, $host, $path);
    }

    /**
     * Get the request URI
     */
    public function uri(): string
    {
        $requestUri = (string) $this->server->get('REQUEST_URI');
        $path = Str::before($requestUri, '?');
        $query = substr($requestUri, strlen($path));
        // Only the path is decoded, keeping encoded the characters that would change its structure (/, ?, #)
        $path = rawurldecode(str_ireplace(['%2F', '%3F', '%23'], ['%252F', '%253F', '%2523'], $path));
        $root = $this->root();
        if (str_starts_with($path, $root)) {
            $path = Path::join(['/', Str::removeStart($path, $root)]);
        }
        return $path . $query;
    }

    /**
     * Get the request absolute URI
     */
    public function absoluteUri(): string
    {
        return $this->baseUri() . ltrim($this->uri(), '/');
    }

    /**
     * Get the request IP address
     */
    public function ip(): ?string
    {
        $ip = $this->server->get('REMOTE_ADDR');

        if (!$this->isFromTrustedProxy()) {
            return $ip;
        }

        // Each proxy appends the address it received the request from, so only the leftmost addresses can be set by the client.
        // The client address is then the rightmost one that is not of a trusted proxy
        foreach (array_reverse($this->getForwardedDirective('for')) as $forwardedFor) {
            // Remove brackets and ports, as in `[2001:db8::1]:4711` or `192.0.2.1:8080`
            $address = preg_replace('/^\[(.+)\](?::\d+)?$|^([^:]+):\d+$/', '$1$2', $forwardedFor);

            // Addresses before unknown or obfuscated ones, like `unknown` or `_hidden`, cannot be trusted
            if ($address === null || !Constraint::isIp($address)) {
                break;
            }

            if (!in_array($address, $this->trustedProxies, true)) {
                return $address;
            }
        }

        return $ip;
    }

    /**
     * Get the request host name
     *
     * @throws UnexpectedValueException If the host is invalid
     */
    public function host(): ?string
    {
        $host = $this->headers->get('Host')
            ?? $this->server->get('SERVER_NAME')
            ?? $this->server->get('SERVER_ADDR');

        if ($this->isFromTrustedProxy()) {
            $host = $this->getForwardedDirective('host')[0] ?? $host;
        }

        if ($host === null) {
            return null;
        }

        // Normalize host by converting to lowercase and trimming whitespace
        $host = strtolower(trim($host));

        if (Constraint::isIpv6($ipv6 = (string) preg_replace('/^\[|\](:\d+)?$/', '', $host))) {
            return "[{$ipv6}]";
        }

        // Remove port number
        $host = (string) preg_replace('/:\d+$/', '', $host);

        if (Constraint::isHostname($host)) {
            return $host;
        }

        throw new UnexpectedValueException(sprintf('Invalid host: "%s"', $host));
    }

    /**
     * Get the request port
     */
    public function port(): ?int
    {
        $port = (int) $this->server->get('SERVER_PORT', 80);

        if ($this->isFromTrustedProxy()) {
            // Proxies which forward the scheme without the port use the default one
            $default = $this->getForwardedDirective('proto') !== [] ? self::DEFAULT_PORTS[$this->isSecure() ? 'https' : 'http'] : $port;
            return (int) ($this->getForwardedDirective('port')[0] ?? $default);
        }

        return $port;
    }

    /**
     * Get the request content length
     */
    public function contentLength(): ?int
    {
        return $this->server->has('CONTENT_LENGTH')
            ? (int) $this->server->get('CONTENT_LENGTH')
            : null;
    }

    /**
     * Get the request referer
     */
    public function referer(): ?string
    {
        return $this->headers->get('Referer');
    }

    /**
     * Validate the request referer, optionally checking a specific path
     */
    public function validateReferer(string $path = '/'): bool
    {
        $base = Uri::normalize(Uri::base($this->absoluteUri()) . Str::wrap($path, '/'));
        return str_starts_with((string) $this->referer(), $base);
    }

    /**
     * Get the request server protocol
     */
    public function protocol(): ?string
    {
        return $this->server->get('SERVER_PROTOCOL');
    }

    /**
     * Get the request user agent
     */
    public function userAgent(): ?string
    {
        return $this->headers->get('User-Agent');
    }

    /**
     * Get the accepted MIME types with quality values
     *
     * @return array<float>
     */
    public function mimeTypes(): array
    {
        return $this->mimeTypes ??= Header::parseQualityValues($this->headers->get('Accept', '*/*'));
    }

    /**
     * Get the accepted encodings with quality values
     *
     * @return array<float>
     */
    public function encodings(): array
    {
        return $this->encodings ??= Header::parseQualityValues($this->headers->get('Accept-Encoding', '*'));
    }

    /**
     * Get the accepted languages with quality values
     *
     * @return array<float>
     */
    public function languages(): array
    {
        return $this->languages ??= Header::parseQualityValues($this->headers->get('Accept-Language', '*'));
    }

    /**
     * Get the request raw GET or POST data
     */
    public function content(): ?string
    {
        if ($this->method() === RequestMethod::GET) {
            return $this->server->get('QUERY_STRING');
        }
        return @file_get_contents('php://input') ?: null;
    }

    /**
     * Check if the request is secure
     */
    public function isSecure(): bool
    {
        // Some servers give an empty value if the connection is not secure
        $https = !in_array(strtolower((string) $this->server->get('HTTPS')), ['', 'off'], true);

        if ($this->isFromTrustedProxy() && ($proto = $this->getForwardedDirective('proto')) !== []) {
            return in_array(strtolower($proto[0]), ['https', 'on', 'ssl', '1'], true);
        }

        return $https;
    }

    /**
     * Check if the request comes from localhost
     *
     * Requests forwarded by untrusted proxies are never considered as coming from localhost,
     * since a proxy running on the same host would make every client appear as local
     */
    public function isLocalhost(): bool
    {
        if (!$this->isFromTrustedProxy() && $this->isForwarded()) {
            return false;
        }

        return in_array($this->ip(), self::LOCALHOST_IP_ADDRESSES, true);
    }

    /**
     * Check if the request has been forwarded by a proxy
     *
     * @since 2.4.0
     */
    public function isForwarded(): bool
    {
        return array_any(self::FORWARDING_HEADERS, fn(string $header) => $this->headers->has($header));
    }

    /**
     * Check if the request is an XMLHttpRequest
     */
    public function isXmlHttpRequest(): bool
    {
        return strtolower((string) $this->headers->get('X-Requested-With')) === 'xmlhttprequest';
    }

    /**
     * Get the request type
     */
    public function type(): RequestType
    {
        return $this->isXmlHttpRequest() ? RequestType::XmlHttpRequest : RequestType::Http;
    }

    /**
     * Set the trusted proxies
     *
     * @param list<string> $proxies
     */
    public function setTrustedProxies(array $proxies): void
    {
        $this->trustedProxies = $proxies;
    }

    /**
     * Check if the request comes from a trusted proxy
     */
    public function isFromTrustedProxy(): bool
    {
        return in_array($this->server->get('REMOTE_ADDR', ''), $this->trustedProxies, true);
    }

    /**
     * Create a new Request instance from PHP globals
     */
    public static function fromGlobals(): Request
    {
        return new self(
            $_POST,
            $_GET,
            array_filter($_COOKIE, is_string(...)),
            $_FILES,
            $_SERVER,
        );
    }

    /**
     * Get the request input data. Corresponds to `$_POST`
     *
     * @return RequestData<array<string, string>>
     */
    public function input(): RequestData
    {
        return $this->input;
    }

    /**
     * Get the request query data. Corresponds to `$_GET`
     *
     * @return RequestData<array<string, string>>
     */
    public function query(): RequestData
    {
        return $this->query;
    }

    /**
     * Get the request cookies data. Corresponds to `$_COOKIE`
     *
     * @return RequestData<array<string, string>>
     */
    public function cookies(): RequestData
    {
        return $this->cookies;
    }

    /**
     * Get the request files data. Corresponds to a normalized version of `$_FILES`
     */
    public function files(): FilesData
    {
        return $this->files;
    }

    /**
     * Get the request server data. Corresponds to `$_SERVER`
     */
    public function server(): ServerData
    {
        return $this->server;
    }

    /**
     * Get the request headers data
     */
    public function headers(): HeadersData
    {
        return $this->headers;
    }

    /**
     * Get the session associated with the request or create a new one
     */
    public function session(): Session
    {
        return $this->session ??= new Session($this);
    }

    /**
     * Check if the request has the ID of an existing session
     */
    public function hasPreviousSession(): bool
    {
        return $this->session()->hasPrevious();
    }

    /**
     * Initialize the request data
     *
     * @param array<string, string> $input
     * @param array<string, string> $query
     * @param array<string, string> $cookies
     * @param array<mixed>          $files
     * @param array<string, string> $server
     */
    protected function initialize(array $input, array $query, array $cookies, array $files, array $server): void
    {
        $this->input = new RequestData($this->prepareKeys($input));
        $this->query = new RequestData($this->prepareKeys($query));
        $this->files = new FilesData($this->prepareFiles($files));
        $this->cookies = new RequestData($cookies);
        $this->server = new ServerData($server);
        $this->headers = new HeadersData($this->server->getHeaders());
    }

    /**
     * Get the forwarded directives
     *
     * @return array<array<string, string>>
     */
    protected function getForwardedDirectives(): array
    {
        if (isset($this->forwardedDirectives)) {
            return $this->forwardedDirectives;
        }

        $directives = [];

        if (($forwardedHeader = $this->headers->get('Forwarded')) !== null) {
            $directives = array_map(Header::combine(...), Header::split(strtolower((string) $forwardedHeader), ',;='));
        } else {
            foreach (self::FORWARDED_DIRECTIVES as $name) {
                if (($xForwarededHeader = $this->headers->get('X-Forwarded-' . ucfirst($name))) !== null) {
                    foreach (Header::split($xForwarededHeader, ',') as $i => $value) {
                        $directives[$i][$name] = $value;
                    }
                }
            }
        }

        return $this->forwardedDirectives = $directives;
    }

    /**
     * Get a forwarded directive
     *
     * @throws InvalidArgumentException If the forwarded directive is invalid
     *
     * @return list<string>
     */
    protected function getForwardedDirective(string $name): array
    {
        $name = strtolower($name);

        if (!in_array($name, self::FORWARDED_DIRECTIVES, true)) {
            throw new InvalidArgumentException('Invalid forwarded directive');
        }

        $result = [];

        foreach ($this->getForwardedDirectives() as $proxy) {
            if (isset($proxy[$name])) {
                $result[] = $proxy[$name];
            }
        }

        return $result;
    }

    /**
     * Prepare the data keys by decoding URL-encoded characters
     *
     * @since 2.2.0
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param array<TKey, TValue> $data
     *
     * @return array<TKey, TValue>
     */
    protected function prepareKeys(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $result[is_string($key) ? rawurldecode($key) : $key] = is_array($value) ? $this->prepareKeys($value) : $value;
        }

        /** @var array<TKey, TValue> $result */
        return $result;
    }

    /**
     * Normalize the files data
     *
     * @param array<mixed> $files
     * @param string|null  $parentName Name of the parent field of nested files
     *
     * @return array<mixed>
     */
    protected function prepareFiles(array $files, ?string $parentName = null): array
    {
        $result = [];

        foreach ($files as $fieldName => $data) {
            $fieldName = rawurldecode((string) $fieldName);

            // Nested fields are named like in forms, e.g. `form[images]`
            $name = $parentName === null ? $fieldName : "{$parentName}[{$fieldName}]";

            if (is_array($data['name'])) {
                $fieldFiles = [];

                foreach (array_keys($data['name']) as $i) {
                    $props = [
                        'name'      => $data['name'][$i],
                        'full_path' => $data['full_path'][$i] ?? '',
                        'type'      => $data['type'][$i] ?? '',
                        'tmp_name'  => $data['tmp_name'][$i] ?? '',
                        'error'     => $data['error'][$i] ?? '',
                        'size'      => $data['size'][$i] ?? '',
                    ];

                    // Keys are kept, so that the files of different nested fields do not replace each other
                    $fieldFiles[$i] = is_array($data['name'][$i])
                        ? $this->prepareFiles([$i => $props], $name)[$i]
                        : new UploadedFile(is_int($i) ? $name : "{$name}[{$i}]", $props);
                }

                $result[$fieldName] = $fieldFiles;
            } else {
                $result[$fieldName] = new UploadedFile($name, $data);
            }
        }

        return $result;
    }
}
