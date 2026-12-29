<?php

namespace Formwork\Pages;

use Formwork\Collections\AbstractCollection;
use Formwork\Router\Router;
use Formwork\Site;

/**
 * Creates the pagination of page collections
 */
final readonly class PaginationFactory
{
    public function __construct(
        private Site $site,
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
        $pagination = new Pagination($collection, max(0, $length), $this->site, $this->router);
        $pagination->setCurrentPage(max(1, min($currentPage, $pagination->pages())));

        return $pagination;
    }
}
