<?php

namespace Formwork\Collections;

/**
 * Interface for collections which can be paginated
 *
 * @template T
 */
interface Paginable
{
    /**
     * Get the pagination for the collection
     *
     * @return Pagination<T>
     */
    public function pagination(): Pagination;

    /**
     * Paginate the collection
     *
     * @return AbstractCollection<T>
     */
    public function paginate(int $length, int $currentPage): AbstractCollection;
}
