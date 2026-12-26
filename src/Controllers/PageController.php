<?php

namespace Formwork\Controllers;

use Closure;
use Formwork\Files\File;
use Formwork\Http\FileResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Pages\Events\PageOutputEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Page;
use Formwork\Pages\Pages;
use Formwork\Pages\PagesCache;
use Formwork\Pages\PageStatuses;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use Formwork\Site;

final class PageController extends AbstractController
{
    public function __construct(
        private Container $container,
        private Site $site,
        private Pages $pages,
        private PageStatuses $pageStatuses,
        private PagesCache $pagesCache,
    ) {
        $this->container->call(parent::__construct(...));
    }

    /**
     * PageController@load action
     */
    public function load(RouteParams $routeParams): Response
    {
        if ($this->site->get('maintenance.enabled') && !$this->app->panel()->isLoggedIn()) {
            return $this->getMaintenanceResponse();
        }

        $route = $routeParams->get('page', $this->config->getString('system.pages.index'));

        if ($resolvedAlias = $this->site->resolveRouteAlias($route)) {
            $route = $resolvedAlias;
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
     * Get the response to visitors when the site is under maintenance
     */
    private function getMaintenanceResponse(): Response
    {
        $responseStatus = ResponseStatus::ServiceUnavailable;
        $page = $this->site->get('maintenance.page');

        if ($page instanceof Page && $page->isPublished()) {
            return $this->getPageResponse($page, $responseStatus);
        }

        return new Response($this->view('@system.errors.maintenance', ['status' => $responseStatus->code(), 'message' => $responseStatus->message()]), $responseStatus);
    }

    /**
     * Get the response for a page
     *
     * @param ResponseStatus|null $responseStatus Status of the response, or `null` for the one of the page
     */
    private function getPageResponse(Page $page, ?ResponseStatus $responseStatus = null): Response
    {
        $requestedPage = $this->app->current() ?? $this->app->setCurrent($page);

        $output = $requestedPage->render();

        // The template controller may have changed the current page (e.g. to the error page)
        $page = $this->app->current() ?? $requestedPage;

        $this->events->dispatch(new PageOutputEvent($page, $output));

        $response = new Response($output, $responseStatus ?? $page->responseStatus(), $page->headers());

        if ($this->pagesCache->accepts($requestedPage) && $this->pagesCache->accepts($page)) {
            $this->pagesCache->save($page, $response);
        }

        return $response;
    }
}
