<?php

namespace Formwork\Pages;

use Formwork\App;
use Formwork\Cache\CacheManager;
use Formwork\Config\Config;
use Formwork\Content\ContentTypes;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Utils\FileSystem;
use RuntimeException;

/**
 * Registers the services of the pages
 *
 * @since 3.0.0
 */
final class PagesServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(PaginationFactory::class);

        $container->define(PageCollectionFactory::class);

        $container->define(PageStatuses::class);

        $container->define(PageResponseCache::class);

        $container->define(Pages::class)
            ->parameter('name', 'pages')
            ->parameter('path', $this->path(...))
            ->parameter('cache', static fn(CacheManager $cacheManager) => $cacheManager->get('queries'));

        $container->onResolved(ContentTypes::class, static fn(ContentTypes $contentTypes) => $contentTypes->add('pages', static fn(Pages $pages): Pages => $pages));
    }

    public function boot(App $app): void {}

    /**
     * Get the path of the pages, checking that they are not still in the directory used before Formwork 3.0
     */
    private function path(Config $config, App $app): string
    {
        $path = $config->getString('system.pages.path');
        $oldPath = $app->rootPath() . '/site/pages';

        if (!FileSystem::isDirectory($path, assertExists: false) && FileSystem::isDirectory($oldPath, assertExists: false)) {
            throw new RuntimeException(sprintf('The pages of the site must be moved from "%s" to "%s": the directory has changed in Formwork 3.0', $oldPath, $path));
        }

        return $path;
    }
}
