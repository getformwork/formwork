<?php

namespace Formwork\Collections;

use Formwork\Utils\Constraint;
use InvalidArgumentException;

/**
 * Splits a collection into numbered pages of the same length
 *
 * @template T
 */
class Pagination
{
    /**
     * Number of all items to paginate
     */
    protected int $count = 0;

    /**
     * Number of pagination pages
     */
    protected int $pages = 0;

    /**
     * Current pagination page
     */
    protected int $currentPage = 1;

    /**
     * @param AbstractCollection<T> $collection Collection to paginate
     * @param int                   $length     Number of items in each pagination page
     */
    public function __construct(
        AbstractCollection $collection,
        protected readonly int $length,
    ) {
        if ($this->length <= 0) {
            throw new InvalidArgumentException('Pagination length must be greater than 0');
        }
        $this->count = $collection->count();
        $this->pages = $this->count > 0 ? (int) ceil($this->count / $this->length) : 1;
    }

    /**
     * Get the current page
     */
    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function setCurrentPage(int $currentPage): void
    {
        if (!Constraint::isInIntegerRange($currentPage, 1, $this->pages)) {
            throw new InvalidArgumentException("Current page must be between 1 and {$this->pages}");
        }
        $this->currentPage = $currentPage;
    }

    /**
     * Get the pagination length
     */
    public function length(): int
    {
        return $this->length;
    }

    /**
     * Get the current pagination offset
     */
    public function offset(): int
    {
        return ($this->currentPage - 1) * $this->length;
    }

    public function pages(): int
    {
        return $this->pages;
    }

    /**
     * Check if the pagination has more than one page
     */
    public function hasPages(): bool
    {
        return $this->pages > 1;
    }

    /**
     * Check if a given page number exists
     */
    public function has(int $pageNumber): bool
    {
        return $pageNumber >= 1 && $pageNumber <= $this->pages;
    }

    /**
     * Check if the current page is the first
     */
    public function isFirstPage(): bool
    {
        return $this->currentPage === 1;
    }

    public function firstPage(): int
    {
        return 1;
    }

    /**
     * Check if the current page is the last
     */
    public function isLastPage(): bool
    {
        return $this->currentPage === $this->pages;
    }

    public function lastPage(): int
    {
        return $this->pages;
    }

    /**
     * Check if a previous page exists
     */
    public function hasPreviousPage(): bool
    {
        return !$this->isFirstPage();
    }

    /**
     * Get the previous pagination page number
     */
    public function previousPage(): int
    {
        return ($previous = $this->currentPage - 1) > 0
            ? $previous
            : $this->firstPage();
    }

    /**
     * Check if a next page exists
     */
    public function hasNextPage(): bool
    {
        return !$this->isLastPage();
    }

    /**
     * Get the next pagination page number
     */
    public function nextPage(): int
    {
        return ($next = $this->currentPage + 1) <= $this->pages
            ? $next
            : $this->lastPage();
    }
}
