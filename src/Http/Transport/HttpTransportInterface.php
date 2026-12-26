<?php

namespace Formwork\Http\Transport;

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
     * @return array{handle: resource, headers: list<string>}
     */
    public function open(string $uri, array $contextOptions): array;
}
