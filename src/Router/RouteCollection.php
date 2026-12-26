<?php

namespace Formwork\Router;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Collection of routes by name
 *
 * @extends AbstractCollection<Route>
 */
#[Collection(dataType: Route::class, associative: true, mutable: true)]
class RouteCollection extends AbstractCollection
{
    /**
     * Add route to the collection
     *
     * @param Route $route
     */
    public function add($route): void
    {
        $this->set($route->getName(), $route);
    }
}
