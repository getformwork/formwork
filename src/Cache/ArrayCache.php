<?php

namespace Formwork\Cache;

/**
 * Keeps cached values in memory for the duration of the request
 */
class ArrayCache extends AbstractCache implements CountableCache
{
    /**
     * @var array<string, CacheItemInterface>
     */
    protected array $items = [];

    public function clear(): bool
    {
        $this->items = [];
        return true;
    }

    public function count(): int
    {
        return count($this->items);
    }

    protected function read(string $key): ?CacheItemInterface
    {
        return $this->items[$key] ?? null;
    }

    protected function write(string $key, CacheItemInterface $cacheItem): void
    {
        $this->items[$key] = $cacheItem;
    }

    protected function remove(string $key): void
    {
        unset($this->items[$key]);
    }
}
