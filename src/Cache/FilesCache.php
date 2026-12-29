<?php

namespace Formwork\Cache;

use DateInterval;
use Formwork\Parsers\Php;
use Formwork\Utils\FileSystem;
use Throwable;

/**
 * Saves cached values in files
 */
class FilesCache extends AbstractCache implements CountableCache
{
    /**
     * @param string                $path       Cache path
     * @param DateInterval|int|null $defaultTtl Cached data time-to-live
     */
    public function __construct(
        protected readonly string $path,
        int|DateInterval|null $defaultTtl = null,
    ) {
        parent::__construct($defaultTtl);
    }

    /**
     * Get the cache path
     *
     * @since 2.4.0
     */
    public function path(): string
    {
        return $this->path;
    }

    public function clear(): bool
    {
        if (FileSystem::isDirectory($this->path, assertExists: false)) {
            // Collect the files first, as deleting them while reading the directory may skip some entries
            foreach (iterator_to_array(FileSystem::listFiles($this->path, includeHidden: true)) as $file) {
                FileSystem::delete(FileSystem::joinPaths($this->path, $file));
            }
        }
        return true;
    }

    public function count(): int
    {
        if (!FileSystem::exists($this->path)) {
            return 0;
        }
        return count(iterator_to_array(FileSystem::listFiles($this->path)));
    }

    protected function read(string $key): ?CacheItemInterface
    {
        $file = $this->getFile($key);

        if (!FileSystem::exists($file)) {
            return null;
        }

        try {
            $cacheItem = Php::parseFile($file);
        } catch (Throwable) {
            $cacheItem = null;
        }

        // Damaged files are the same as missing ones, as their value can always be stored again
        if (!$cacheItem instanceof CacheItem) {
            FileSystem::delete($file);
            return null;
        }

        return $cacheItem;
    }

    protected function write(string $key, CacheItemInterface $cacheItem): void
    {
        if (!FileSystem::exists($this->path)) {
            FileSystem::createDirectory($this->path, recursive: true);
        }

        Php::encodeToFile($cacheItem, $this->getFile($key));
    }

    protected function remove(string $key): void
    {
        if (FileSystem::exists($file = $this->getFile($key))) {
            FileSystem::delete($file);
        }
    }

    protected function getFile(string $key): string
    {
        return FileSystem::joinPaths($this->path, hash('sha256', $key));
    }
}
