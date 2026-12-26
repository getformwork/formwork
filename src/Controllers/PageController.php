<?php

namespace Formwork\Controllers;

use Closure;
use Formwork\Cache\AbstractCache;
use Formwork\Fields\Values\DateValue;
use Formwork\Files\File;
use Formwork\Http\FileResponse;
use Formwork\Http\RequestMethod;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Pages\Events\PageOutputEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Page;
use Formwork\Pages\Pages;
use Formwork\Pages\PageStatuses;
use Formwork\Router\RouteParams;
use Formwork\Services\Attributes\Service;
use Formwork\Services\Container;
use Formwork\Site;
use Formwork\Statistics\Statistics;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;

final class PageController extends AbstractController
{
    public function __construct(
        private Container $container,
        private Site $site,
        private Pages $pages,
        private PageStatuses $pageStatuses,
        #[Service('cache.pages')]
        private AbstractCache $cache,
        private Users $users,
    ) {
        $this->container->call(parent::__construct(...));
    }

    /**
     * PageController@load action
     */
    public function load(RouteParams $routeParams, Statistics $statistics): Response
    {
        $trackable = $this->config->getBool('site.statistics.enabled');

        if ($this->isMaintenanceEnabled()) {
            $trackable = false;

            if (($maintenancePage = $this->site->get('maintenance.page')) instanceof Page) {
                $route = $maintenancePage->route();
            } else {
                $status = ResponseStatus::ServiceUnavailable;
                return new Response($this->view('@system.errors.maintenance', ['status' => $status->code(), 'message' => $status->message()]), $status);
            }
        }

        if (!isset($route)) {
            $route = $routeParams->get('page', $this->config->getString('system.pages.index'));

            if ($resolvedAlias = $this->site->resolveRouteAlias($route)) {
                $route = $resolvedAlias;
            }
        }

        $page = $this->pages->find($route);

        // Files are requested more often than the routes defined by the pages, which are slower to find
        if ($page === null && ($file = $this->findFile($route, $this->pages->find(...))) !== null) {
            return new FileResponse($file->path(), autoEtag: true, autoLastModified: true);
        }

        $isDefinedRoute = $page === null;
        $page ??= $this->pages->resolve($route);

        if ($page !== null) {
            $address = $page->canonicalRoute() ?? ($isDefinedRoute ? $page->route() : null);

            // Pages which cannot be opened must not be revealed by the redirect
            if (
                $address !== null
                && $address !== Pages::normalizeRoute($routeParams->get('page', '/'))
                && $page->routable()
                && ($page->isPublished() || $this->pageStatuses->get($page->status()) !== null)
            ) {
                return $this->redirect($this->router->rewrite(['page' => $address]), ResponseStatus::MovedPermanently);
            }

            if ($routeParams->has('paginationPage') && !$page->scheme()->options()->get('allowPagination', false)) {
                return $this->getPageResponse($this->pages->error());
            }

            if ($routeParams->has('taxonomy') && !$page->scheme()->options()->get('allowTaxonomy', false)) {
                return $this->getPageResponse($this->pages->error());
            }

            if ($this->shouldClearCacheForScheduledPublication($page)) {
                $this->cache->clear();
                FileSystem::touch($this->pages->path());
            }

            if ($page->routable()) {
                $pageStatus = $this->pageStatuses->get($page->status());

                try {
                    $response = $pageStatus?->respond($page, $this->request);
                } catch (PageNotFoundException) {
                    return $this->getPageResponse($this->pages->error());
                }

                if ($response !== null) {
                    return $response;
                }

                // Added statuses decide by themselves who can open the page, even if it is not published for everyone
                if ($pageStatus !== null || $page->isPublished()) {
                    if ($trackable) {
                        $statistics->trackVisit();
                    }
                    return $this->getPageResponse($page);
                }
            }
        } elseif (($file = $this->findFile($route, $this->pages->resolve(...))) !== null) {
            return new FileResponse($file->path(), autoEtag: true, autoLastModified: true);
        }

        return $this->getPageResponse($this->pages->error());
    }

    /**
     * PageController@error action
     */
    public function error(): Response
    {
        return $this->getPageResponse($this->pages->error());
    }

    /**
     * Find the file of a page from its route
     *
     * @param Closure(string): ?Page $findPage
     */
    private function findFile(string $route, Closure $findPage): ?File
    {
        $pageRoute = dirname($route);

        if ($pageRoute === '.') {
            $pageRoute = $this->config->getString('system.pages.index');
        }

        return $findPage($pageRoute)?->files()->get(basename($route));
    }

    /**
     * Check if maintenance mode is enabled and the user is not logged in
     */
    private function isMaintenanceEnabled(): bool
    {
        return $this->site->get('maintenance.enabled') && !$this->app->panel()->isLoggedIn();
    }

    /**
     * Check if the cache should be cleared for a page with scheduled publication
     */
    private function shouldClearCacheForScheduledPublication(Page $page): bool
    {
        if (!$this->isCacheEnabled()) {
            return false;
        }

        if ($page->status() !== Page::PAGE_STATUS_SCHEDULED) {
            return false;
        }

        $date = $page->get($page->isPublished() ? 'publishDate' : 'unpublishDate');
        $time = $date instanceof DateValue ? $date->toTimestamp() : null;

        return $time !== null && !$this->pages->modifiedSince($time);
    }

    /**
     * Get the response for a page
     */
    private function getPageResponse(Page $page): Response
    {
        $page = $this->app->current() ?? $this->app->setCurrent($page);

        // Use requested route as cache key to include parameters like pagination and tags,
        // prefixed with the current language when there are multiple ones, since it is removed from the route
        $languages = $this->app->languages();
        $cacheKey = rawurlencode(($languages->hasMultiple() ? "/{$languages->current()}" : '') . $this->router->request());

        $cacheable = $cacheKey !== '' && $this->isPageCacheable($page);

        if ($cacheable && ($cachedResponse = $this->getCachedResponse($cacheKey)) !== null) {
            return $cachedResponse;
        }

        $output = $page->render();

        // The template controller may have changed the current page (e.g. to the error page)
        if (($currentPage = $this->app->current()) !== null && $currentPage !== $page) {
            $page = $currentPage;

            if (!$this->isPageCacheable($page)) {
                $cacheable = false;
            }
        }

        $headers = [];

        if ($cacheable) {
            $lastModifiedTime = max($page->lastModifiedTime(), $this->pages->lastModifiedTime());
            $headers = [
                'ETag'          => Str::wrap(hash('sha256', "{$output}:{$lastModifiedTime}"), '"'),
                'Last-Modified' => gmdate('D, d M Y H:i:s T', $lastModifiedTime),
            ];
        }

        $this->events->dispatch(new PageOutputEvent($page, $output));

        $response = new Response($output, $page->responseStatus(), $page->headers() + $headers);

        if ($cacheable) {
            $this->cache->set($cacheKey, $response, $this->getPageCacheTtl($page));
        }

        return $response;
    }

    /**
     * Return whether the pages cache is enabled
     */
    private function isCacheEnabled(): bool
    {
        return $this->config->getBool('system.cache.stores.pages.enabled');
    }

    /**
     * Get the cache time-to-live set by the page, if any
     */
    private function getPageCacheTtl(Page $page): ?int
    {
        $ttl = $page->get('cache.ttl');

        return is_int($ttl) ? $ttl : null;
    }

    /**
     * Return whether the page is cacheable
     */
    private function isPageCacheable(Page $page): bool
    {
        if (!$this->isCacheEnabled()) {
            return false;
        }

        if ($this->isMaintenanceEnabled()) {
            return false;
        }

        // The output may depend on the logged in user, so it must neither be served from nor saved to the cache
        if ($this->users->loggedIn() !== null) {
            return false;
        }

        return $this->isRequestCacheable()
            && $page->cacheable()
            && ($this->pageStatuses->get($page->status())?->isCacheable() ?? true)
            && !$page->isErrorPage();
    }

    /**
     * Return whether the request is cacheable
     */
    private function isRequestCacheable(): bool
    {
        return in_array($this->request->method(), [RequestMethod::GET, RequestMethod::HEAD], true)
            && $this->request->query()->isEmpty();
    }

    /**
     * Get a cached response for a given key, if it exists and is still valid
     *
     * @param non-empty-string $key
     */
    private function getCachedResponse(string $key): ?Response
    {
        $cacheItem = $this->cache->getItem($key);

        if ($cacheItem === null) {
            return null;
        }

        if ($this->pages->modifiedSince($cacheItem->cachedTime())) {
            $this->cache->delete($key);
            return null;
        }

        $response = $cacheItem->value();

        if (!$response instanceof Response) {
            $this->cache->delete($key);
            return null;
        }

        return $response;
    }
}
