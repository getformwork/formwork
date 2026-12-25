<?php

namespace Formwork\Pages\Traits;

use Formwork\App;
use Formwork\Data\Attributes\Getter;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Schemes\Scheme;
use Formwork\Site;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use RuntimeException;
use UnexpectedValueException;

trait PageTraversal
{
    /**
     * Parent page
     */
    protected Page|Site|null $parent;

    /**
     * Collection of page children
     *
     * @final
     */
    protected PageCollection $children;

    /**
     * Collection of page descendants
     *
     * @final
     */
    protected PageCollection $descendants;

    /**
     * Collection of page ancestors
     *
     * @final
     */
    protected PageCollection $ancestors;

    /**
     * Collection of page siblings
     *
     * @final
     */
    protected PageCollection $siblings;

    /**
     * Collection of page siblings containing the page itself
     *
     * @final
     */
    protected PageCollection $inclusiveSiblings;

    /**
     * Get page or site path
     */
    abstract public function contentPath(): ?string;

    /**
     * Get page or site route
     */
    abstract public function route(): ?string;

    /**
     * Return whether the page is site
     */
    abstract public function isSite(): bool;

    /**
     * Get the site the page belongs to
     */
    abstract public function site(): Site;

    /**
     * Get page or site scheme
     */
    abstract public function scheme(): Scheme;

    /**
     * Get parent page or site
     */
    #[Getter]
    public function parent(): Page|Site|null
    {
        if (isset($this->parent)) {
            return $this->parent;
        }

        if ($this->contentPath() === null) {
            return null;
        }

        $parentPath = FileSystem::joinPaths(dirname($this->contentPath()), '/');

        if ($parentPath === $this->site()->contentPath()) {
            return $this->parent = $this->site();
        }

        return $this->parent = $this->site()->retrievePage($parentPath);
    }

    /**
     * Return whether the page has a parent
     */
    public function hasParent(): bool
    {
        return $this->parent() !== null;
    }

    /**
     * Return whether the page is parent of the specified one
     */
    public function isParentOf(Page|Site $page): bool
    {
        return $page->parent() === $this;
    }

    /**
     * Return children pages
     */
    #[Getter]
    public function children(): PageCollection
    {
        if (isset($this->children)) {
            return $this->children;
        }

        if ($this->contentPath() === null) {
            return $this->children = $this->app()->getService(PageCollectionFactory::class)->make([]);
        }

        return $this->children = $this->sortChildren($this->site()->retrievePages($this->contentPath()));
    }

    /**
     * Return whether the page scheme defines the order of the children with the `children.sort` option
     *
     * @since 3.0.0
     */
    public function hasSortedChildren(): bool
    {
        return $this->scheme()->options()->get('children.sort', []) !== [];
    }

    /**
     * Return whether the page scheme allows the children to be reordered by the users
     *
     * @since 3.0.0
     */
    public function hasOrderableChildren(): bool
    {
        return !$this->hasSortedChildren() && $this->scheme()->options()->get('children.orderable', true);
    }

    /**
     * Return whether the page has children
     */
    public function hasChildren(): bool
    {
        return !$this->children()->isEmpty();
    }

    /**
     * Return whether the page is child of the specified one
     */
    public function isChildOf(Page|Site $page): bool
    {
        return $page->children()->contains($this);
    }

    /**
     * Return descendant pages
     */
    #[Getter]
    public function descendants(): PageCollection
    {
        if (isset($this->descendants)) {
            return $this->descendants;
        }

        if ($this->contentPath() === null) {
            return $this->descendants = $this->app()->getService(PageCollectionFactory::class)->make([]);
        }

        return $this->descendants = $this->site()->retrievePages($this->contentPath(), recursive: true);
    }

    /**
     * Return whether the page has descendants
     */
    public function hasDescendants(): bool
    {
        return !$this->descendants()->isEmpty();
    }

    /**
     * Return whether the page is descendant of the specified one
     */
    public function isDescendantOf(Page|Site $page): bool
    {
        return $this->ancestors()->contains($page);
    }

    /**
     * Return ancestor pages
     */
    #[Getter]
    public function ancestors(): PageCollection
    {
        if (isset($this->ancestors)) {
            return $this->ancestors;
        }

        $ancestors = [];

        $page = $this;

        while (($parent = $page->parent()) !== null) {
            $ancestors[$parent->route() ?? ''] = $parent;
            $page = $parent;
        }

        return $this->ancestors = $this->app()->getService(PageCollectionFactory::class)->make($ancestors);
    }

    /**
     * Return whether the page has ancestors
     */
    public function hasAncestors(): bool
    {
        return !$this->ancestors()->isEmpty();
    }

    /**
     * Return whether the page is ancestor of the specified one
     */
    public function isAncestorOf(Page|Site $page): bool
    {
        return $page->ancestors()->contains($this);
    }

    /**
     * Return sibling pages
     */
    #[Getter]
    public function siblings(): PageCollection
    {
        return $this->siblings ?? ($this->siblings = $this->inclusiveSiblings()->without($this));
    }

    /**
     * Return a collection containing the page and its siblings
     */
    #[Getter]
    public function inclusiveSiblings(): PageCollection
    {
        if (isset($this->inclusiveSiblings)) {
            return $this->inclusiveSiblings;
        }

        if ($this->contentPath() === null || $this->parent() === null) {
            return $this->inclusiveSiblings = $this->app()->getService(PageCollectionFactory::class)->make([$this->route() ?? '' => $this]);
        }

        return $this->inclusiveSiblings = $this->parent()->children();
    }

    /**
     * Return whether the page has siblings
     */
    public function hasSiblings(): bool
    {
        return !$this->siblings()->isEmpty();
    }

    /**
     * Return whether the page is sibling of the specified one
     */
    public function isSiblingOf(Page|Site $page): bool
    {
        return $page->siblings()->contains($this);
    }

    /**
     * Return the previous sibling of the page
     */
    public function previousSibling(): ?Page
    {
        /** @var ?Page */
        return $this->inclusiveSiblings()->nth($this->index() - 1);
    }

    /**
     * Return the next sibling of the page
     */
    public function nextSibling(): ?Page
    {
        /** @var ?Page */
        return $this->inclusiveSiblings()->nth($this->index() + 1);
    }

    /**
     * Return the page index between its siblings
     */
    public function index(): int
    {
        return $this->inclusiveSiblings()->indexOf($this)
            ?? throw new RuntimeException('Unexpected missing of self');
    }

    /**
     * Return the page level in the hierarchy
     */
    public function level(): int
    {
        return $this->ancestors()->count();
    }

    /**
     * Get the application instance
     */
    abstract protected function app(): App;

    /**
     * Sort the children as defined by the page scheme, otherwise leave them in the order of their directories
     *
     * @throws UnexpectedValueException If the direction of sorting is invalid
     */
    private function sortChildren(PageCollection $pageCollection): PageCollection
    {
        // Sorting is stable, so the first criterion must be the last to be applied
        foreach (array_reverse($this->scheme()->options()->get('children.sort', [])) as $key => $direction) {
            $values = Arr::map($pageCollection->toArray(), fn(Page $page): mixed => $page->sortValue($key));

            $pageCollection = $pageCollection->sort(
                direction: match ($direction) {
                    'asc'   => SORT_ASC,
                    'desc'  => SORT_DESC,
                    default => throw new UnexpectedValueException(sprintf('Invalid direction for the option "children.sort.%s", "asc" or "desc" expected', $key)),
                },
                type: array_all($values, fn(mixed $value): bool => is_int($value)) ? SORT_NUMERIC : SORT_NATURAL,
                sortBy: $values,
            );
        }

        return $pageCollection;
    }
}
