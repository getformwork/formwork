<?php

namespace Formwork\Controllers;

use Formwork\Content\Items;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Pages\Events\PageOutputEvent;
use Formwork\Pages\Page;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use UnexpectedValueException;

/**
 * Displays the items of content types which have their own pages
 */
final class ItemsController extends AbstractController
{
    public function __construct(
        private Container $container,
        private Items $items,
    ) {
        $this->container->call(parent::__construct(...));
    }

    /**
     * ItemsController@load action
     */
    public function load(RouteParams $routeParams): Response
    {
        if ($this->app->site()->get('maintenance.enabled') && $this->app->site()->users()->loggedIn() === null) {
            return $this->forward(PageController::class, 'load');
        }

        $item = $this->items->find($routeParams->get('id')) ?? throw new UnexpectedValueException('The route must match only existing items');

        $output = $this->app->setCurrentPage($item)->render();

        // The template controller may have changed the current item, e.g. to the error page
        $current = $this->app->currentPage();

        if ($current instanceof Page) {
            $this->events->dispatch(new PageOutputEvent($current, $output));

            return new Response($output, $current->responseStatus(), $current->headers());
        }

        return new Response($output, ResponseStatus::OK);
    }
}
