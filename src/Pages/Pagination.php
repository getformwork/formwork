<?php

namespace Formwork\Pages;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Pagination as BasePagination;
use Formwork\Pages\Traits\PaginationUri;
use Formwork\Router\Router;
use Formwork\Site;

/**
 * Splits a page collection into numbered pages and builds their URIs
 *
 * @extends BasePagination<mixed>
 */
class Pagination extends BasePagination
{
    use PaginationUri;

    /**
     * @param AbstractCollection<mixed> $collection
     */
    public function __construct(
        AbstractCollection $collection,
        int $length,
        protected Site $site,
        protected Router $router,
    ) {
        parent::__construct($collection, $length);
    }
}
