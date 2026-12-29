<?php

namespace Formwork\Http;

use Countable;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataCountableIterator;
use Formwork\Data\Traits\DataMultipleGetter;
use Formwork\Data\Traits\DataMultipleSetter;
use IteratorAggregate;

/**
 * Stores, reads and removes the headers of an HTTP response
 *
 * @implements IteratorAggregate<string, string>
 */
class ResponseHeaders implements Arrayable, Countable, IteratorAggregate
{
    use DataArrayable;

    /** @use DataCountableIterator<array<string, string>> */
    use DataCountableIterator;

    /** @use DataMultipleGetter<array<string, string>> */
    use DataMultipleGetter {
        has as protected baseHas;
        get as protected baseGet;
    }

    /** @use DataMultipleSetter<array<string, string>> */
    use DataMultipleSetter {
        set as protected baseSet;
        remove as protected baseRemove;
    }

    /**
     * @param array<string, string> $data
     */
    public function __construct(array $data)
    {
        $this->initialize($data);
    }

    /**
     * Check if there are no headers
     */
    public function isEmpty(): bool
    {
        return count($this) === 0;
    }

    public function has(string $key): bool
    {
        return $this->baseHas(Header::fixHeaderName($key));
    }

    /**
     * @template TDefault
     *
     * @param TDefault $default
     *
     * @return string|TDefault
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->baseGet(Header::fixHeaderName($key), $default);
    }

    /**
     * @param string $value
     */
    public function set(string $key, mixed $value): void
    {
        $this->baseSet(Header::fixHeaderName($key), $value);
        ksort($this->data);
    }

    public function remove(string $key): void
    {
        $this->baseRemove(Header::fixHeaderName($key));
    }

    /**
     * Initialize the headers
     *
     * @param array<string, string> $headers
     */
    protected function initialize(array $headers): void
    {
        $this->data = Header::fixHeaderNames($headers);
        ksort($this->data);
    }
}
