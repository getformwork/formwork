<?php

namespace Formwork\Router;

use Formwork\Collections\AbstractCollection;

/**
 * @extends AbstractCollection<Route>
 */
class RouteCollection extends AbstractCollection
{
    protected bool $associative = true;

    protected ?string $dataType = Route::class;

    protected bool $mutable = true;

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
