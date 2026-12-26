<?php

namespace Formwork\Pages;

use Formwork\Cache\AbstractCache;
use Formwork\Config\Config;
use Formwork\Content\ContentTypes;
use Formwork\Content\Items;
use Formwork\Http\Request;
use Formwork\Http\RequestMethod;
use Formwork\Http\Response;
use Formwork\Languages\Languages;
use Formwork\Router\Router;
use Formwork\Services\Attributes\Service;
use Formwork\Site;
use Formwork\Users\Users;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;

/**
 * Responses of the pages already rendered, which are served as long as no page nor any other content changes
 *
 * @since 3.0.0
 */
final readonly class PagesCache
{
    public function __construct(
        private Config $config,
        private Request $request,
        private Router $router,
        private Languages $languages,
        private Site $site,
        private Pages $pages,
        private PageStatuses $pageStatuses,
        private ContentTypes $contentTypes,
        private Users $users,
        #[Service('cache.pages')]
        private AbstractCache $cache,
    ) {}

    /**
     * Get the cached response to the current request, or `null` if there is none
     */
    public function get(): ?Response
    {
        if (!$this->isAvailable()) {
            return null;
        }

        $key = $this->key();
        $cacheItem = $this->cache->getItem($key);

        if ($cacheItem === null) {
            return null;
        }

        $response = $cacheItem->value();

        if (!$response instanceof Response || $this->isContentModifiedSince($cacheItem->cachedTime())) {
            $this->cache->delete($key);
            return null;
        }

        return $response;
    }

    /**
     * Return whether the response to the current request can be saved if it displays the given page
     */
    public function accepts(Page $page): bool
    {
        return $this->isAvailable()
            && $page->cacheable()
            && !$page->isErrorPage()
            && ($this->pageStatuses->get($page->status())?->isCacheable() ?? true);
    }

    /**
     * Save the response to the current request
     */
    public function save(Page $page, Response $response): void
    {
        $lastModifiedTime = max($page->lastModifiedTime(), ...Arr::map($this->contentPaths(), FileSystem::lastModifiedTime(...)));

        $headers = [
            'ETag'          => Str::wrap(hash('sha256', "{$response->content()}:{$lastModifiedTime}"), '"'),
            'Last-Modified' => gmdate('D, d M Y H:i:s T', $lastModifiedTime),
        ];

        foreach ($headers as $name => $value) {
            if (!$response->headers()->has($name)) {
                $response->headers()->set($name, $value);
            }
        }

        $this->cache->set($this->key(), $response, $this->ttl($page));
    }

    /**
     * Return whether the cache can be used for the current request
     *
     * What logged in users see may depend on them, so it must neither be served from nor saved to the cache
     */
    private function isAvailable(): bool
    {
        return $this->config->getBool('system.cache.stores.pages.enabled')
            && in_array($this->request->method(), [RequestMethod::GET, RequestMethod::HEAD], true)
            && $this->request->query()->isEmpty()
            && !$this->site->get('maintenance.enabled')
            && $this->users->loggedIn() === null;
    }

    /**
     * Return whether any content has been modified since the given time, as pages can display also the other ones
     */
    private function isContentModifiedSince(int $time): bool
    {
        return array_any($this->contentPaths(), static fn(string $path): bool => FileSystem::directoryModifiedSince($path, $time));
    }

    /**
     * Get the paths of the folders with the pages and with the items of the other content types
     *
     * @return non-empty-list<string>
     */
    private function contentPaths(): array
    {
        $paths = [$this->pages->path()];

        foreach ($this->contentTypes->names() as $name) {
            $contentType = $this->contentTypes->get($name);

            if ($contentType instanceof Items && FileSystem::isDirectory($contentType->path(), assertExists: false)) {
                $paths[] = $contentType->path();
            }
        }

        return $paths;
    }

    /**
     * Get the key of the current request, which includes parameters like pagination and tags
     *
     * The current language is added when there are multiple ones, since it is removed from the route
     *
     * @return non-empty-string
     */
    private function key(): string
    {
        $language = $this->languages->hasMultiple() ? "{$this->languages->current()}/" : '';

        return rawurlencode("/{$language}" . ltrim($this->router->request(), '/'));
    }

    /**
     * Get the seconds a response can be kept, at most until a scheduled page is published or no longer published
     */
    private function ttl(Page $page): ?int
    {
        $ttl = $page->get('cache.ttl') ?? $this->config->get('system.cache.stores.pages.ttl');
        $nextChange = $this->pages->nextScheduledChange();

        $limits = array_filter([$ttl, $nextChange !== null ? max(1, $nextChange - time()) : null], is_int(...));

        return $limits !== [] ? min($limits) : null;
    }
}
