<?php

namespace Formwork\Cache;

use Formwork\Data\Contracts\ArraySerializable;

/**
 * Interface for cached items
 */
interface CacheItemInterface extends ArraySerializable
{
    public function __construct(mixed $value, ?int $expirationTime, int $cachedTime);

    /**
     * Return the cached value
     */
    public function value(): mixed;

    /**
     * Return the expiration time
     */
    public function expirationTime(): ?int;

    /**
     * Return the caching time
     */
    public function cachedTime(): int;

    /**
     * Return whether the cache item is expired
     *
     * @since 2.4.0
     */
    public function isExpired(): bool;
}
