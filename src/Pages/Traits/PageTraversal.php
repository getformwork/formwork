<?php

namespace Formwork\Pages\Traits;

use Formwork\App;
use Formwork\Data\Attributes\Getter;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PageContentType;
use Formwork\Schemes\Scheme;
use Formwork\Utils\Path;
use RuntimeException;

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
     * Get page path
     */
    abstract public function contentPath(): ?string;

    /**
     * Get page path relative to the content path
     */
    abstract public function relativePath(): ?string;

    /**
     * Get page route
     */
    abstract public function route(): ?string;

    /**
     * Get page scheme
     */
    abstract public function scheme(): Scheme;

    /**
     * Get parent page, or `null` for the pages of the first level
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
            ? $this->contentType()->at($parentPath . DIRECTORY_SEPARATOR)
            : null;
    }

    /**
     * Return whether the page has a parent, that is it does not belong to the first level
     */
    public function hasParent(): bool
    {
        return $this->parent() !== null;
    }

    /**
     * Return whether the page is parent of the specified one
     */
    public function isParentOf(Page $page): bool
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

        return $this->children = $this->contentType()->childrenOf($this);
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
    public function isChildOf(Page $page): bool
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

        if ($this->relativePath() === null) {
            return $this->descendants = $this->app()->getService(PageCollectionFactory::class)->make([]);
        }

        return $this->descendants = $this->contentType()->under($this->relativePath(), recursive: true);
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
    public function isDescendantOf(Page $page): bool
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
    public function isAncestorOf(Page $page): bool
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

        if ($this->contentPath() === null) {
            return $this->inclusiveSiblings = $this->app()->getService(PageCollectionFactory::class)->make([$this->route() ?? '' => $this]);
        }

        return $this->inclusiveSiblings = $this->parent()?->children() ?? $this->contentType()->topLevel();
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
    public function isSiblingOf(Page $page): bool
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
     * Return the page level in the hierarchy, which is `1` for the pages of the first level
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
     * Get the content type the page belongs to
     */
    abstract protected function contentType(): PageContentType;
}
