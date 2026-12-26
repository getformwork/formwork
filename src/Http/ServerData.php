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
     * Get the headers from the server data
     *
     * @internal
     *
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        $headers = Arr::filter($this->data, function ($value, $key) {
            switch (true) {
                case str_starts_with($key, 'HTTP_'):
                case in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH']):
                    return true;

                default:
                    return false;
            }
        });

        return Arr::mapKeys($headers, fn($key) => Str::after($key, 'HTTP_'));
    }
}
