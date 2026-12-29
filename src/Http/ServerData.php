<?php

namespace Formwork\Http;

use Formwork\Utils\Arr;
use Formwork\Utils\Str;

/**
 * Gives access to the server and environment variables of a request
 *
 * @extends RequestData<array<string, string>>
 */
class ServerData extends RequestData
{
    /**
     * Get the headers from the server data, with the names in uppercase and with underscores, e.g. `ACCEPT_LANGUAGE`
     *
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        $headers = Arr::filter($this->data, fn($value, $key) => str_starts_with($key, 'HTTP_') || in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true));

        return Arr::mapKeys($headers, fn($key) => Str::after($key, 'HTTP_'));
    }
}
