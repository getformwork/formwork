<?php

namespace Formwork\Pages;

use Formwork\Collections\Pagination as BasePagination;
use Formwork\Pages\Traits\PaginationUri;
use Formwork\Router\Router;
use Formwork\Site;

/**
 * @extends BasePagination<Page|Site>
 */
class Pagination extends BasePagination
{
    use PaginationUri;

    public function __construct(
        PageCollection $pageCollection,
        int $length,
        protected Site $site,
        protected Router $router,
    ) {
        parent::__construct($pageCollection, $length);
    }
}
