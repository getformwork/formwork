<?php

namespace Formwork\Pages;

use Formwork\Collections\Criteria;
use Formwork\Content\Query;
use Formwork\Utils\Arr;
use Formwork\Utils\Str;
use UnexpectedValueException;

/**
 * Finds pages using conditions which depend on their schemes and taxonomies
 *
 * @since 3.0.0
 *
 * @extends Query<Page, PageCollection>
 */
final class PageQuery extends Query
{
    public function __construct(
        private readonly Pages $pages,
        private readonly PageCollectionFactory $pageCollectionFactory,
        private readonly PaginationFactory $paginationFactory,
    ) {
        parent::__construct($pages);
    }

    /**
     * Get only the children of a page, or the pages of the first level if it is `null`
     *
     * @see Page::children()
     * @see Pages::childrenOf()
     *
     * @throws UnexpectedValueException If the direction of sorting is invalid
     */
    public function childrenOf(?Page $page): static
    {
        $query = $this->where('parent', $page?->route() ?? '/');

        foreach (($page ?? $this->pages)->scheme()->sortOption('children.sort') as $field => $direction) {
            $query = $query->sortBy($field, $direction);
        }

        return $query;
    }

    /**
     * Get only the pages published at the moment
     *
     * @see PageCollection::published()
     */
    public function published(): static
    {
        return $this->where('published', true);
    }

    /**
     * Get only the listed pages
     *
     * @see PageCollection::listed()
     */
    public function listed(): static
    {
        return $this->where('listed', true);
    }

    /**
     * Get only the routable pages
     *
     * @see PageCollection::routable()
     */
    public function routable(): static
    {
        return $this->where('routable', true);
    }

    /**
     * Get only the pages having the given taxonomy terms
     *
     * @param array<string, list<string>> $taxonomy Taxonomy terms to filter by
     * @param bool                        $slug     Whether the provided terms are slugs
     *
     * @see PageCollection::havingTaxonomy()
     */
    public function havingTaxonomy(array $taxonomy, bool $slug = false): static
    {
        $query = $this;

        foreach ($taxonomy as $name => $terms) {
            if ($slug) {
                // All the terms are requested at once, so that wrong slugs do not fill the cache
                $terms = Arr::filter($this->pages->taxonomyTerms($name), static fn(string $term): bool => in_array(Str::slug($term), $terms, true));
            }

            $query = $terms !== []
                ? $query->where(static function (Criteria $criteria) use ($name, $terms): void {
                    foreach ($terms as $term) {
                        $criteria->orWhere("taxonomy.{$name}", 'contains', $term);
                    }
                })
                : $query->where('route', 'in', []);
        }

        return $query;
    }

    /**
     * Get a page of the results
     *
     * @param int $length      Number of items per page
     * @param int $currentPage Current page number
     *
     * @see PageCollection::paginate()
     */
    public function paginate(int $length, int $currentPage): PageCollection
    {
        // All the routes are requested at once, so that the cached result is the same for any page number
        $routes = $this->ids();

        $pagination = $this->paginationFactory->make($routes, $length, $currentPage);
        $routes = $routes->slice($pagination->offset(), $pagination->length())->values();

        return $this->pageCollectionFactory->make(array_filter(array_combine($routes, array_map($this->pages->find(...), $routes))), $pagination);
    }
}
