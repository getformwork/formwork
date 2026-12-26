<?php

namespace Formwork\Router;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Collection of route filters by name
 *
 * @extends AbstractCollection<RouteFilter>
 */
#[Collection(dataType: RouteFilter::class, associative: true, mutable: true)]
class RouteFilterCollection extends AbstractCollection
{
    /**
     * Add filter to collection
     *
     * @param RouteFilter $filter
     */
    public function add($filter): void
    {
        $this->set($filter->getName(), $filter);
    }
}
