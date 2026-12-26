<?php

namespace Formwork\Pages;

use Formwork\App;
use Formwork\Collections\AbstractCollection;
use Formwork\Router\Router;

/**
 * Creates the pagination of page collections
 */
final class PaginationFactory
{
    public function __construct(
        private App $app,
        private Router $router,
    ) {}

    /**
     * Create a new Pagination instance
     *
     * @param AbstractCollection<mixed> $collection
     * @param int                       $currentPage Current page number. If there is no such page the nearest one is used
     */
    public function make(AbstractCollection $collection, int $length, int $currentPage = 1): Pagination
    {
        $pagination = new Pagination($collection, max(0, $length), $this->app->site(), $this->router);
        $pagination->setCurrentPage(max(1, min($currentPage, $pagination->pages())));

        return $pagination;
    }
}
