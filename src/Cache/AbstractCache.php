<?php

namespace Formwork\Cache;

use DateInterval;
use DateTimeImmutable;
use Formwork\Cache\Exceptions\InvalidKeyException;
use Psr\SimpleCache\CacheInterface;

/**
 * Base class of all caches: it checks the keys and the expiration of the items, which are stored by its subclasses
 */
abstract class AbstractCache implements CacheInterface
{
    public const string RESERVED_KEY_CHARACTERS = '{}()/\@:';

    /**
     * @param DateInterval|int|null $defaultTtl Cached data time-to-live
     */
    public function __construct(
        protected readonly int|DateInterval|null $defaultTtl = null,
    ) {}

    /**
     * Get the default time-to-live of cached items
     *
     * @since 2.4.0
     */
    public function defaultTtl(): int|DateInterval|null
    {
        return $this->defaultTtl;
    }

    /**
     * Get a cached item
     *
     * @template TDefault of mixed
     *
     * @param non-empty-string $key
     * @param TDefault         $default
     *
     * @throws InvalidKeyException If the key is not valid
     *
     * @return mixed|TDefault
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return ($cacheItem = $this->getItem($key)) !== null
            ? $cacheItem->value()
            : $default;
    }

    /**
     * Save data to the cache
     *
     * @param non-empty-string $key
     *
     * @throws InvalidKeyException If the key is not valid
     */
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $this->assertValidKey($key);

        $cachedTime = time();
        $expirationTime = ($ttl = $this->parseTtl($ttl ?? $this->defaultTtl)) !== null
            ? $cachedTime + $ttl
            : null;

        $cacheItem = new CacheItem($value, $expirationTime, $cachedTime);

        if ($cacheItem->isExpired()) {
            $this->remove($key);
        } else {
            $this->write($key, $cacheItem);
        }

        return true;
    }

    /**
     * Delete a cached item
     *
     * @param non-empty-string $key
     *
     * @throws InvalidKeyException If the key is not valid
     */
    public function delete(string $key): bool
    {
        $this->assertValidKey($key);
        $this->remove($key);
        return true;
    }

    /**
     * Clear the cache
     */
    abstract public function clear(): bool;

    /**
     * Get multiple items from the cache
     *
     * @param iterable<non-empty-string> $keys
     *
     * @throws InvalidKeyException If any of the keys is not valid
     *
     * @return iterable<non-empty-string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->get($key, $default);
        }
        return $result;
    }

    /**
     * Set multiple cache items
     *
     * @param iterable<non-empty-string, mixed> $values
     *
     * @throws InvalidKeyException If any of the keys is not valid
     */
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        $success = true;
        foreach ($values as $key => $value) {
            $success = $this->set($key, $value, $ttl) && $success;
        }
        return $success;
    }

    /**
     * Delete multiple cache items
     *
     * @param iterable<non-empty-string> $keys
     *
     * @throws InvalidKeyException If any of the keys is not valid
     */
    public function deleteMultiple(iterable $keys): bool
    {
        $success = true;
        foreach ($keys as $key) {
            $success = $this->delete($key) && $success;
        }
        return $success;
    }

    /**
     * Check if an item is cached
     *
     * @param non-empty-string $key
     *
     * @throws InvalidKeyException If the key is not valid
     */
    public function has(string $key): bool
    {
        return $this->getItem($key) !== null;
    }

    /**
     * Check if multiple items are cached
     *
     * @param iterable<non-empty-string> $keys
     *
     * @throws InvalidKeyException If any of the keys is not valid
     */
    public function hasMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            if (!$this->has($key)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Get the time when an item was cached
     *
     * @param non-empty-string $key
     *
     * @throws InvalidKeyException If the key is not valid
     *
     * @return int|null Timestamp, or `null` if the item is not cached
     */
    public function cachedTime(string $key): ?int
    {
        return $this->getItem($key)?->cachedTime();
    }

    /**
     * Get a cached item as a `CacheItemInterface` object
     *
     * @param non-empty-string $key
     *
     * @since 2.4.0
     *
     * @internal
     *
     * @throws InvalidKeyException If the key is not valid
     */
    public function getItem(string $key): ?CacheItemInterface
    {
        $this->assertValidKey($key);

        $cacheItem = $this->read($key);

        if ($cacheItem?->isExpired()) {
            $this->remove($key);
            return null;
        }

        return $cacheItem;
    }

    /**
     * Read an item, or return `null` if it is not stored
     *
     * @since 3.0.0
     */
    abstract protected function read(string $key): ?CacheItemInterface;

    /**
     * Store an item, replacing the one with the same key
     *
     * @since 3.0.0
     */
    abstract protected function write(string $key, CacheItemInterface $cacheItem): void;

    /**
     * Remove an item, if it is stored
     *
     * @since 3.0.0
     */
    abstract protected function remove(string $key): void;

    /**
     * Check if a cache key is valid
     *
     * @since 2.4.0
     */
    protected function isValidKey(string $key): bool
    {
        return $key !== '' && strcspn($key, self::RESERVED_KEY_CHARACTERS) === strlen($key);
    }

    /**
     * Parse a time-to-live value and return it as an integer
     *
     * @since 2.4.0
     *
     * @return int|null Seconds, or `null` if there is no expiration
     */
    protected function parseTtl(int|DateInterval|null $ttl): ?int
    {
        return $ttl instanceof DateInterval
            ? ($now = new DateTimeImmutable())->add($ttl)->getTimestamp() - $now->getTimestamp()
            : $ttl;
    }

    /**
     * Ensure that a cache key is valid
     *
     * @throws InvalidKeyException If the key is not valid
     */
    private function assertValidKey(string $key): void
    {
        if (!$this->isValidKey($key)) {
            throw new InvalidKeyException(sprintf('Key "%s" is not valid', $key));
        }
    }
}
