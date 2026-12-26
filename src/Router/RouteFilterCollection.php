<?php

namespace Formwork\Router;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Groups route filters by name
 *
 * @extends AbstractCollection<RouteFilter>
 */
#[Collection(dataType: RouteFilter::class, associative: true, mutable: true)]
class RouteFilterCollection extends AbstractCollection
{
    /**
     * Add a filter to the collection
     *
     * @param RouteFilter $filter
     */
    public function add($filter): void
    {
        $this->set($filter->getName(), $filter);
    }
}
