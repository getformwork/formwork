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
}
