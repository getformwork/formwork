<?php

namespace Formwork\Pages\Traits;

use Formwork\App;
use Formwork\Data\Attributes\Getter;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\Pages;
use Formwork\Utils\Path;
use RuntimeException;

/**
 * Provides the parent, children, siblings and other relatives of a page
 */
trait PageTraversal
{
    /**
     * Parent page, `null` for the pages of the first level or `false` if not determined yet
     */
    protected Page|false|null $parent = false;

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
     * Get the page path relative to the content path
     */
    abstract public function relativePath(): ?string;

    /**
     * Get the page route
     */
    abstract public function route(): ?string;

    /**
     * Get the parent page, or `null` for the pages of the first level
     */
    #[Getter]
    public function parent(): ?Page
    {
        if ($this->parent !== false) {
            return $this->parent;
        }

        if ($this->relativePath() === null) {
            return null;
        }

        $parentPath = Path::dirname($this->relativePath(), DIRECTORY_SEPARATOR);

        return $this->parent = $parentPath !== DIRECTORY_SEPARATOR
            ? $this->pages()->at($parentPath . DIRECTORY_SEPARATOR)
            : null;
    }

    /**
     * Get the children pages
     */
    #[Getter]
    public function children(): PageCollection
    {
        if (isset($this->children)) {
            return $this->children;
        }

        if ($this->relativePath() === null) {
            return $this->children = $this->app()->getService(PageCollectionFactory::class)->make([]);
        }

        return $this->children = $this->pages()->childrenOf($this);
    }

    /**
     * Check if the page has children
     */
    public function hasChildren(): bool
    {
        return !$this->children()->isEmpty();
    }

    /**
     * Get the descendant pages
     */
    #[Getter]
    public function descendants(): PageCollection
    {
        if (isset($this->descendants)) {
            return $this->descendants;
        }

        if ($this->relativePath() === null) {
            return $this->descendants = $this->app()->getService(PageCollectionFactory::class)->make([]);
        }

        return $this->descendants = $this->pages()->under($this->relativePath(), recursive: true);
    }

    /**
     * Check if the page is a descendant of the given one
     */
    public function isDescendantOf(Page $page): bool
    {
        return $this->ancestors()->contains($page);
    }

    /**
     * Get the ancestor pages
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
     * Get the sibling pages
     */
    #[Getter]
    public function siblings(): PageCollection
    {
        return $this->siblings ?? ($this->siblings = $this->inclusiveSiblings()->without($this));
    }

    /**
     * Get the page and its siblings
     */
    #[Getter]
    public function inclusiveSiblings(): PageCollection
    {
        if (isset($this->inclusiveSiblings)) {
            return $this->inclusiveSiblings;
        }

        if ($this->relativePath() === null) {
            return $this->inclusiveSiblings = $this->app()->getService(PageCollectionFactory::class)->make([$this->route() ?? '' => $this]);
        }

        return $this->inclusiveSiblings = ($this->parent() ?? $this->pages())->children();
    }

    /**
     * Get the previous sibling of the page
     *
     * @return Page|null Previous page, or `null` if the page is the first
     */
    public function previousSibling(): ?Page
    {
        /** @var ?Page */
        return $this->inclusiveSiblings()->nth($this->index() - 1);
    }

    /**
     * Get the next sibling of the page
     *
     * @return Page|null Next page, or `null` if the page is the last
     */
    public function nextSibling(): ?Page
    {
        /** @var ?Page */
        return $this->inclusiveSiblings()->nth($this->index() + 1);
    }

    /**
     * Get the index of the page among its siblings
     */
    public function index(): int
    {
        return $this->inclusiveSiblings()->indexOf($this)
            ?? throw new RuntimeException('Unexpected missing of self');
    }

    /**
     * Get the page level in the hierarchy, which is `1` for the pages of the first level
     */
    public function level(): int
    {
        return $this->ancestors()->count() + 1;
    }

    /**
     * Get the application instance
     */
    abstract protected function app(): App;

    /**
     * Get the pages which the page belongs to
     */
    abstract protected function pages(): Pages;
}
