<?php

namespace Formwork\Http\Transport;

use Formwork\Http\Exceptions\ConnectionException;
use RuntimeException;

/**
 * Interface for the connections of the HTTP client
 */
interface HttpTransportInterface
{
    /**
     * Send a request and return the response stream with its raw header lines
     *
     * The header lines include the ones of the redirects, each response starting with its HTTP status line
     *
     * @param array<string, array<string, mixed>> $contextOptions
     *
     * @throws ConnectionException If the connection fails
     * @throws RuntimeException    If the response has no headers
     *
     * @return array{handle: resource, headers: list<string>}
     */
    public function open(string $uri, array $contextOptions): array;
}
