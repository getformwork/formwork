<?php

namespace Formwork\Pages;

use Formwork\App;
use Formwork\Cache\AbstractCache;
use Formwork\Config\Config;
use Formwork\Content\ContentTypes;
use Formwork\Content\Entries;
use Formwork\Http\Request;
use Formwork\Http\RequestMethod;
use Formwork\Http\Response;
use Formwork\Languages\Languages;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Router\Router;
use Formwork\Services\Attributes\Service;
use Formwork\Site;
use Formwork\Users\Users;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;

/**
 * Keeps the responses of the pages already rendered, as long as nothing they depend on changes
 *
 * @since 3.0.0
 */
final readonly class PageResponseCache
{
    /**
     * Key of the next scheduled change
     */
    private const string NEXT_SCHEDULED_CHANGE_KEY = 'next-scheduled-change';

    public function __construct(
        private App $app,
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

        if (!$response instanceof Response || $this->isModifiedSince($cacheItem->cachedTime())) {
            $this->cache->delete($key);
            return null;
        }

        return $response;
    }

    /**
     * Check if the response to the current request can be saved if it displays the given page
     *
     * It must be called after rendering the page. A response which uses the session is only for the current visitor, as it
     * may contain a CSRF token
     */
    public function accepts(Page $page): bool
    {
        return $this->isAvailable()
            && !$this->request->session()->isStarted()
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
     * Check if the cache can be used for the current request
     *
     * The cache is never used for logged in users
     */
    private function isAvailable(): bool
    {
        return $this->config->getBool('system.cache.stores.pages.enabled')
            && in_array($this->request->method(), [RequestMethod::GET, RequestMethod::HEAD], true)
            && $this->request->query()->isEmpty()
            && !$this->site->get('maintenance.enabled')
            && $this->users->current() === null;
    }

    /**
     * Check if anything the pages depend on has been modified since the given time
     */
    private function isModifiedSince(int $time): bool
    {
        if ($this->checksOnlyDirectories()) {
            return array_any($this->contentPaths(), static fn(string $path): bool => FileSystem::lastModifiedTime($path) > $time);
        }

        return array_any(
            [...$this->contentPaths(), ...$this->displayPaths()],
            static fn(string $path): bool => FileSystem::directoryModifiedSince($path, $time),
        );
    }

    /**
     * Check if only the content directories are checked for changes
     */
    private function checksOnlyDirectories(): bool
    {
        return $this->config->getString('system.cache.stores.pages.check') === 'directory';
    }

    /**
     * Get the paths of the directories with the pages and with the items of the other content types
     *
     * @return non-empty-list<string>
     */
    private function contentPaths(): array
    {
        $paths = [$this->pages->path()];

        foreach ($this->contentTypes->names() as $name) {
            $contentType = $this->contentTypes->get($name);

            if ($contentType instanceof Entries && FileSystem::isDirectory($contentType->path(), assertExists: false)) {
                $paths[] = $contentType->path();
            }
        }

        return $paths;
    }

    /**
     * Get the paths of the directories with the files which affect how the content is displayed
     *
     * @return list<string>
     */
    private function displayPaths(): array
    {
        $paths = [
            $this->config->getString('system.templates.path'),
            $this->config->getString('system.schemes.paths.site'),
            $this->app->rootPath() . '/site/config',
        ];

        return array_values(array_filter($paths, static fn(string $path): bool => FileSystem::isDirectory($path, assertExists: false)));
    }

    /**
     * Get the key of the current request
     *
     * @return non-empty-string
     */
    private function key(): string
    {
        $language = $this->languages->hasMultiple() ? "{$this->languages->current()}/" : '';

        // Pages may contain absolute URIs
        return rawurlencode($this->request->baseUri() . $language . ltrim($this->router->requestPath(), '/'));
    }

    /**
     * Get the lifetime of a response in seconds
     */
    private function ttl(Page $page): ?int
    {
        $ttl = $page->get('cache.ttl') ?? $this->config->get('system.cache.stores.pages.ttl');
        $nextChange = $this->nextScheduledChange();

        $limits = array_filter([$ttl, $nextChange !== null ? max(1, $nextChange - time()) : null], is_int(...));

        return $limits !== [] ? min($limits) : null;
    }

    /**
     * Get the time of the next scheduled change, if any
     */
    private function nextScheduledChange(): ?int
    {
        if (!$this->checksOnlyDirectories()) {
            return $this->findNextScheduledChange();
        }

        $cacheItem = $this->cache->getItem(self::NEXT_SCHEDULED_CHANGE_KEY);
        $value = $cacheItem?->value();

        if ($cacheItem !== null && is_array($value) && !$this->isModifiedSince($cacheItem->cachedTime())) {
            return $value['time'];
        }

        $time = $this->findNextScheduledChange();
        $this->cache->set(self::NEXT_SCHEDULED_CHANGE_KEY, ['time' => $time], $time !== null ? max(1, $time - time()) : null);

        return $time;
    }

    /**
     * Find the first time from which a scheduled page is published or no longer published, if any
     */
    private function findNextScheduledChange(): ?int
    {
        $changes = [];

        foreach ($this->pages->where('status', Page::PAGE_STATUS_SCHEDULED)->select('publishDate', 'unpublishDate') as $dates) {
            $changes[] = $this->pageStatuses->schedule($dates['publishDate'], $dates['unpublishDate'])->nextChange(time());
        }

        $changes = array_filter($changes);

        return $changes !== [] ? min($changes) : null;
    }
}
