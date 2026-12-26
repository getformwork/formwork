<?php

namespace Formwork\Http;

/**
 * Redirects the client to another URI with an HTTP response
 */
class RedirectResponse extends Response
{
    public function __construct(string $uri, ResponseStatus $responseStatus = ResponseStatus::Found, array $headers = [])
    {
        parent::__construct('', $responseStatus, [...$headers, 'Location' => $uri]);
    }
}
