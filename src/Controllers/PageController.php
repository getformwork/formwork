<?php

namespace Formwork\Controllers;

use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Http\Exceptions\ResponseException;
use Formwork\Http\FileResponse;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Pages\Events\PageOutputEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Page;
use Formwork\Pages\PageResponseCache;
use Formwork\Pages\Pages;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use Formwork\Site;
use Formwork\Users\Users;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;

/**
 * Displays the page requested by a visitor, or the error page if there is none
 */
final class PageController extends AbstractController
{
    public function __construct(
        private readonly Container $container,
        private readonly Site $site,
        private readonly Pages $pages,
        private readonly Users $users,
        private readonly PageStatuses $pageStatuses,
        private readonly PageResponseCache $pageResponseCache,
        private readonly ErrorsControllerInterface $errorsController,
    ) {
        $this->container->call(parent::__construct(...));
    }

    /**
     * PageController@load action
     */
    public function load(RouteParams $routeParams): Response
    {
        if ($this->site->get('maintenance.enabled') && $this->users->current() === null) {
            return $this->getMaintenanceResponse();
        }

        try {
            return $this->getResponse($routeParams);
        } catch (PageNotFoundException) {
            return $this->error();
        }
    }

    /**
     * PageController@error action
     */
    public function error(): Response
    {
        try {
            return $this->getPageResponse($this->pages->error());
        } catch (PageNotFoundException) {
            return $this->errorsController->error(ResponseStatus::NotFound);
        } catch (InvalidContentException $e) {
            return $this->errorsController->error(ResponseStatus::NotFound, $e);
        }
    }

    /**
     * Get the response for the requested page or file
     *
     * @throws PageNotFoundException If there is no such page or file, or if it cannot be visited
     */
    private function getResponse(RouteParams $routeParams): Response
    {
        $route = $routeParams->get('page', $this->config->getString('system.pages.index'));
        $page = $this->pages->find($route);

        // Files are requested more often than the routes defined by the pages, which are slower to find
        if ($page === null && ($response = $this->getFileResponse($route)) !== null) {
            return $response;
        }

        $isDefinedRoute = $page === null;
        $page ??= $this->pages->resolve($route) ?? throw new PageNotFoundException();

        if (($redirectRoute = $this->getRedirectRoute($page, $routeParams, $isDefinedRoute)) !== null) {
            $uri = $this->app->uri()->path($this->router->rewrite(['page' => $redirectRoute]));

            return new RedirectResponse(Uri::make(['query' => Uri::query($this->request->uri())], $uri), ResponseStatus::MovedPermanently);
        }

        if (!$page->routable() || !$this->acceptsParams($page, $routeParams)) {
            throw new PageNotFoundException();
        }

        return $this->getStatusResponse($page) ?? $this->getPageResponse($page);
    }

    /**
     * Get the route to redirect to if a page has not been requested with its main route, or `null` if it has
     *
     * @param bool $isDefinedRoute Whether the page has been found from the routes it defines
     */
    private function getRedirectRoute(Page $page, RouteParams $routeParams, bool $isDefinedRoute): ?string
    {
        $route = $page->canonicalRoute() ?? ($isDefinedRoute ? $page->route() : null);

        if ($route === null || $route === Str::wrap($routeParams->get('page', '/'), '/')) {
            return null;
        }

        // Pages which cannot be visited must not be revealed by the redirect
        return $page->routable() && $this->canBeVisited($page) ? $route : null;
    }

    /**
     * Check if a page accepts the pagination and the taxonomy in the requested route
     */
    private function acceptsParams(Page $page, RouteParams $routeParams): bool
    {
        return (!$routeParams->has('paginationPage') || $page->scheme()->options()->get('allowPagination', false))
            && (!$routeParams->has('taxonomy') || $page->scheme()->options()->get('allowTaxonomy', false));
    }

    /**
     * Check if a page can be visited
     *
     * Directories without a content file are not pages, but they can contain subpages and files.
     * Added statuses decide by themselves who can visit the page, even if it is not published for everyone.
     */
    private function canBeVisited(Page $page): bool
    {
        return $page->hasContentFile() && ($page->published() || $this->pageStatuses->get($page->status()) !== null);
    }

    /**
     * Get the response for the file of a page from its route, or `null` if there is no such file
     *
     * @throws PageNotFoundException If the file cannot be accessed
     */
    private function getFileResponse(string $route): ?Response
    {
        $pageRoute = dirname($route);

        try {
            $page = $this->pages->resolve($pageRoute === '.' ? '/' : $pageRoute);
        } catch (InvalidContentException) {
            // Without the page it is not possible to know whether its files are public
            return null;
        }

        $file = $page?->files()->get(basename($route));

        if ($page === null || $file === null) {
            return null;
        }

        $isPublic = $page->published() && $this->pageStatuses->get($page->status()) === null;

        // Logged in users can see the files of all the pages, for the others added statuses decide also who can access them
        $response = $isPublic || $this->users->current() !== null ? null : $this->getStatusResponse($page);

        // Pages which are not routable can be used as containers of shared files
        return $response ?? new FileResponse($file->path(), autoEtag: true, autoLastModified: true);
    }

    /**
     * Get the response given by the page status, or `null` to display the page
     *
     * @throws PageNotFoundException If the page cannot be visited
     */
    private function getStatusResponse(Page $page): ?Response
    {
        return $this->canBeVisited($page)
            ? $this->pageStatuses->get($page->status())?->respond($page, $this->request)
            : throw new PageNotFoundException();
    }

    /**
     * Get the response to visitors when the site is under maintenance
     */
    private function getMaintenanceResponse(): Response
    {
        $responseStatus = ResponseStatus::ServiceUnavailable;
        $page = $this->site->get('maintenance.page');

        if ($page instanceof Page && $page->published()) {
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
        $requestedPage = $this->site->currentPage() ?? $this->site->setCurrentPage($page);

        try {
            $output = $requestedPage->render();
        } catch (ResponseException $e) {
            return $e->response();
        } catch (PageNotFoundException) {
            return $this->errorsController->error(ResponseStatus::NotFound);
        }

        // The template controller may have changed the current page (e.g. to the error page)
        $page = $this->site->currentPage() ?? $requestedPage;

        $this->events->dispatch(new PageOutputEvent($page, $output));

        $response = new Response($output, $responseStatus ?? $page->responseStatus(), $page->headers());

        if ($this->pageResponseCache->accepts($requestedPage) && $this->pageResponseCache->accepts($page)) {
            $this->pageResponseCache->save($page, $response);
        }

        return $response;
    }
}
