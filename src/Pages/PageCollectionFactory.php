<?php

namespace Formwork\Pages;

/**
 * Creates page collections
 */
final class PageCollectionFactory
{
    public function __construct(
        private PaginationFactory $paginationFactory,
    ) {}

    /**
     * Create a new PageCollection instance
     *
     * @param array<int|string, Page> $data
     */
    public function make(array $data): PageCollection
    {
        return new PageCollection($data, $this->paginationFactory);
    }
}
