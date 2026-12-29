<?php

namespace Formwork\Cache;

/**
 * Holds a cached value with its caching and expiration times
 */
class CacheItem implements CacheItemInterface
{
    public function __construct(
        protected readonly mixed $value,
        protected readonly ?int $expirationTime,
        protected readonly int $cachedTime,
    ) {}

    /**
     * Get the cached value
     */
    public function value(): mixed
    {
        return $this->value;
    }

    /**
     * Get the expiration time
     *
     * @return int|null Timestamp, or `null` if the item does not expire
     */
    public function expirationTime(): ?int
    {
        return $this->expirationTime;
    }

    /**
     * Get the caching time
     */
    public function cachedTime(): int
    {
        return $this->cachedTime;
    }

    /**
     * Check if the cache item is expired
     */
    public function isExpired(): bool
    {
        return $this->expirationTime !== null && time() >= $this->expirationTime;
    }

    /**
     * Return an array with the cached item
     */
    public function toArray(): array
    {
        return [
            'value'          => $this->value,
            'expirationTime' => $this->expirationTime,
            'cachedTime'     => $this->cachedTime,
        ];
    }

    /**
     * Create an instance from an array
     *
     * @param array{value: mixed, expirationTime: int, cachedTime: int} $data
     */
    public static function fromArray(array $data): static
    {
        return new static($data['value'], $data['expirationTime'], $data['cachedTime']);
    }
}
