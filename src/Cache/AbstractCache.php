<?php

namespace Formwork\Cache;

use DateInterval;
use DateTimeImmutable;
use Formwork\Cache\Exceptions\InvalidKeyException;
use Psr\SimpleCache\CacheInterface;

/**
 * Base class of all caches: it handles multiple items, keys and time-to-live values
 */
abstract class AbstractCache implements CacheInterface
{
    public const string RESERVED_KEY_CHARACTERS = '{}()/\@:';

    /**
     * Get the default time-to-live of cached items
     *
     * @since 2.4.0
     */
    abstract public function defaultTtl(): int|DateInterval|null;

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
    abstract public function get(string $key, mixed $default = null): mixed;

    /**
     * Save data to the cache
     *
     * @param non-empty-string $key
     *
     * @throws InvalidKeyException If the key is not valid
     */
    abstract public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool;

    /**
     * Delete a cached item
     *
     * @param non-empty-string $key
     *
     * @throws InvalidKeyException If the key is not valid
     */
    abstract public function delete(string $key): bool;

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
    abstract public function has(string $key): bool;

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
    abstract public function cachedTime(string $key): ?int;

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
    abstract public function getItem(string $key): ?CacheItemInterface;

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
}
