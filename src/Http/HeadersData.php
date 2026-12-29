<?php

namespace Formwork\Http;

/**
 * Gives access to the HTTP headers sent with the current request
 *
 * @extends RequestData<array<string, string>>
 */
class HeadersData extends RequestData
{
    /**
     * @param array<string, string> $data
     */
    public function __construct(array $data)
    {
        $this->initialize($data);
    }

    public function has(string $key): bool
    {
        return parent::has($this->fixCase($key));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return parent::get($this->fixCase($key), $default);
    }

    /**
     * Initialize the headers data
     *
     * @param array<string, string> $headers
     */
    protected function initialize(array $headers): void
    {
        $this->data = Header::fixHeaderNames($headers);
        ksort($this->data);
    }

    /**
     * Give a header name the same case as the names in the data
     */
    private function fixCase(string $name): string
    {
        return ucwords(strtolower($name), '-');
    }
}
