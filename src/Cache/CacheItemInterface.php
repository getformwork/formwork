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
     * Get the cached value
     */
    public function value(): mixed;

    /**
     * Get the expiration time
     *
     * @return int|null Timestamp, or `null` if the item does not expire
     */
    public function expirationTime(): ?int;

    /**
     * Get the caching time
     */
    public function cachedTime(): int;

    /**
     * Check if the cache item is expired
     *
     * @since 2.4.0
     */
    public function isExpired(): bool;
}
