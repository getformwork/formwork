<?php

namespace Formwork\Cache;

use Formwork\App;
use Formwork\Commands\CacheCommand;
use Formwork\Config\Config;
use Formwork\Log\LoggerManager;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use InvalidArgumentException;

/**
 * Registers the services of the caches
 *
 * @since 3.0.0
 */
final class CacheServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(CacheManager::class)
            ->onResolved($this->addCaches(...));

        $container->define('cache.pages', static fn(CacheManager $cacheManager) => $cacheManager->get('pages'));

        $container->define('cache.queries', static fn(CacheManager $cacheManager) => $cacheManager->get('queries'));

        $container->define('logger.cache', static fn(LoggerManager $loggerManager) => $loggerManager->get('cache'));
    }

    public function boot(App $app): void
    {
        $app->commands()->add('cache', CacheCommand::class, 'Manage Formwork cache');
    }

    private function addCaches(CacheManager $cacheManager, Container $container, Config $config): void
    {
        foreach (array_keys($config->getArray('system.cache.stores', [])) as $name) {
            $name = (string) $name;

            $cacheManager->add($name, $this->createCache($container, $config, $name));
        }
    }

    /**
     * Create a cache instance from the config of the cache with the given name
     */
    private function createCache(Container $container, Config $config, string $name): AbstractCache
    {
        $key = "system.cache.stores.{$name}";

        $class = $this->getHandlerClass($config->getString("{$key}.handler"));

        $parameters = ['defaultTtl' => $config->get("{$key}.ttl") === null ? null : $config->getInt("{$key}.ttl")];

        if ($class === FilesCache::class) {
            $path = $config->getString("{$key}.path");

            if ($path === '') {
                throw new InvalidArgumentException(sprintf('Invalid "path" option for cache "%s": expected non-empty string', $name));
            }

            $parameters['path'] = $path;
        }

        return $container->build($class, $parameters);
    }

    /**
     * @return class-string<AbstractCache>
     */
    private function getHandlerClass(string $handler): string
    {
        return match ($handler) {
            'files' => FilesCache::class,
            'array' => ArrayCache::class,
            default => throw new InvalidArgumentException(sprintf('Cache handler "%s" is not supported', $handler)),
        };
    }
}
