<?php

namespace Formwork\Controllers;

use Closure;
use Formwork\Http\FileResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Pages\Events\PageOutputEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Page;
use Formwork\Pages\PageRoutes;
use Formwork\Pages\Pages;
use Formwork\Pages\PagesCache;
use Formwork\Pages\PageStatuses;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use Formwork\Site;

/**
 * Displays the page requested by a visitor, or the error page if there is none
 */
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
        if ($this->site->get('maintenance.enabled') && $this->site->users()->loggedIn() === null) {
            return $this->getMaintenanceResponse();
        }

        $route = $routeParams->get('page', $this->config->getString('system.pages.index'));

        $page = $this->pages->find($route);

        // Files are requested more often than the routes defined by the pages, which are slower to find
        if ($page === null && ($response = $this->getFileResponse($route, $this->pages->find(...))) !== null) {
            return $response;
        }

        $isDefinedRoute = $page === null;
        $page ??= $this->pages->resolve($route);

        if ($page !== null) {
            $address = $page->canonicalRoute() ?? ($isDefinedRoute ? $page->route() : null);

            // Pages which cannot be opened must not be revealed by the redirect
            if (
                $address !== null
                && $address !== PageRoutes::normalize($routeParams->get('page', '/'))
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
                if (($response = $this->getStatusResponse($page)) !== null) {
                    return $response;
                }

                // Added statuses decide by themselves who can open the page, even if it is not published for everyone
                if ($page->isPublished() || $this->pageStatuses->get($page->status()) !== null) {
                    return $this->getPageResponse($page);
                }
            }
        } elseif (($response = $this->getFileResponse($route, $this->pages->resolve(...))) !== null) {
            return $response;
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
     * Get the response for the file of a page from its route, or `null` if there is no such file
     *
     * @param Closure(string): ?Page $findPage
     */
    private function getFileResponse(string $route, Closure $findPage): ?Response
    {
        $pageRoute = dirname($route);

        if ($pageRoute === '.') {
            $pageRoute = $this->config->getString('system.pages.index');
        }

        $page = $findPage($pageRoute);
        $file = $page?->files()->get(basename($route));

        if ($page === null || $file === null) {
            return null;
        }

        // Added statuses decide also who can open the files, but logged in users can see the ones of all the pages
        if (
            !$this->pageStatuses->isDefault($page->status())
            && $this->site->users()->loggedIn() === null
            && ($response = $this->getStatusResponse($page)) !== null
        ) {
            return $response;
        }

        return new FileResponse($file->path(), autoEtag: true, autoLastModified: true);
    }

    /**
     * Get the response given by the status in place of the page or of its files, or `null` if they can be opened
     */
    private function getStatusResponse(Page $page): ?Response
    {
        // The status may have been added by a plugin which is no longer enabled
        if (!in_array($page->status(), $this->pageStatuses->names(), true)) {
            return $this->getPageResponse($this->pages->error());
        }

        try {
            return $this->pageStatuses->get($page->status())?->respond($page, $this->request);
        } catch (PageNotFoundException) {
            return $this->getPageResponse($this->pages->error());
        }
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
        $current = $this->app->currentPage();
        $requestedPage = $current instanceof Page ? $current : $this->app->setCurrentPage($page);

        $output = $requestedPage->render();

        // The template controller may have changed the current page (e.g. to the error page)
        $current = $this->app->currentPage();
        $page = $current instanceof Page ? $current : $requestedPage;

        $this->events->dispatch(new PageOutputEvent($page, $output));

        $response = new Response($output, $responseStatus ?? $page->responseStatus(), $page->headers());

        if ($this->pagesCache->accepts($requestedPage) && $this->pagesCache->accepts($page)) {
            $this->pagesCache->save($page, $response);
        }

        return $response;
    }
}
