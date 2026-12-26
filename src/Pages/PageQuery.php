<?php

namespace Formwork\Pages;

use Formwork\Collections\Collection;
use Formwork\Content\Criteria;
use Formwork\Content\Query;
use Formwork\Utils\Str;
use Psr\SimpleCache\CacheInterface;
use UnexpectedValueException;

/**
 * Query on the pages, with the conditions which depend on their schemes and taxonomies
 *
 * Its methods correspond to the ones of the pages and their collections, but only the requested pages are created.
 *
 * @since 3.0.0
 *
 * @extends Query<Page, PageCollection>
 */
final class PageQuery extends Query
{
    public function __construct(
        private readonly Pages $pages,
        private readonly PaginationFactory $paginationFactory,
        ?CacheInterface $cache = null,
    ) {
        parent::__construct($pages, $cache);
    }

    /**
     * Get only the children of a page, or the pages of the first level if it is `null`, sorted as defined by the respective scheme
     *
     * @see Page::children()
     * @see Pages::children()
     *
     * @throws UnexpectedValueException If the direction of sorting is invalid
     */
    public function childrenOf(?Page $page): static
    {
        $query = $this->where('parent', $page?->route() ?? '/');

        foreach (self::sortFromScheme(($page ?? $this->pages)->scheme(), 'children.sort') as $field => $direction) {
            $query = $query->sortBy($field, $direction);
        }

        return $query;
    }

    /**
     * Get only the pages having the specified taxonomy terms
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
                $terms = $this->termsFromSlugs($name, $terms);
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
        // All the paths are requested at once, so that the cached result is the same for any page number
        $paths = Collection::of('string', $this->references());

        $pagination = $this->paginationFactory->make($paths, $length, $currentPage);
        $paths = $paths->slice($pagination->offset(), $pagination->length());

        return $this->pages->collect($paths->values())->withPagination($pagination);
    }

    /**
     * Get the paths of the matching pages, as finding many of them by route would be slow
     */
    protected function references(): array
    {
        return array_column($this->select('relativePath')->toArray(), 'relativePath');
    }

    /**
     * Get the taxonomy terms used by the pages which correspond to the given slugs
     *
     * All the terms are requested at once, so that wrong slugs do not fill the cache
     *
     * @param list<string> $slugs
     *
     * @return list<string>
     */
    private function termsFromSlugs(string $taxonomy, array $slugs): array
    {
        $terms = [];

        foreach ($this->pages->query()->select('template', 'taxonomy') as $page) {
            foreach ((array) $this->pages->comparable($page, "taxonomy.{$taxonomy}", $page['taxonomy'][$taxonomy] ?? []) as $term) {
                if (is_string($term) && !isset($terms[$term]) && in_array(Str::slug($term), $slugs, true)) {
                    $terms[$term] = $term;
                }
            }
        }

        return array_values($terms);
    }
}
