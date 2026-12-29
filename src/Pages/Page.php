<?php

namespace Formwork\Pages;

use Formwork\App;
use Formwork\Content\Model;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Files\FileCollection;
use Formwork\Files\FileFactory;
use Formwork\Http\Exceptions\ResponseException;
use Formwork\Http\ResponseStatus;
use Formwork\Languages\Language;
use Formwork\Languages\Languages;
use Formwork\Metadata\Metadata;
use Formwork\Metadata\MetadataCollection;
use Formwork\Pages\Events\PageLoadedEvent;
use Formwork\Pages\Events\PageRenderEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Pages\Store\ContentFile;
use Formwork\Site;
use Formwork\Templates\Template;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use Formwork\View\Exceptions\RenderingException;
use LogicException;
use RuntimeException;
use Stringable;

/**
 * Represents a page with its fields, content, files and children
 *
 * @phpstan-import-type PageContent from Pages
 */
class Page extends Model implements Stringable
{
    /**
     * Status of the pages which are never published
     */
    public const string PAGE_STATUS_DRAFT = 'draft';

    /**
     * Status of the pages which are always published
     */
    public const string PAGE_STATUS_PUBLISHED = 'published';

    /**
     * Status of the pages which are published only between `publishDate` and `unpublishDate`
     */
    public const string PAGE_STATUS_SCHEDULED = 'scheduled';

    /**
     * Page num regex
     */
    public const string NUM_REGEX = '/^(\d+)-/';

    protected const string MODEL_IDENTIFIER = 'page';

    /**
     * Ignored field names on frontmatter generation
     *
     * @var list<string>
     */
    protected const array IGNORED_FIELD_NAMES = ['content', 'slug', 'template', 'parent'];

    /**
     * Slug regex
     */
    protected const string SLUG_REGEX = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/i';

    /**
     * Page path
     */
    protected ?string $path = null;

    /**
     * Page path relative to the content path
     */
    protected ?string $relativePath = null;

    /**
     * Page route
     */
    protected ?string $route = null;

    /**
     * Page slug
     */
    protected ?string $slug = null;

    /**
     * Page num used to order pages
     */
    protected ?int $num = null;

    /**
     * Page uid (unique identifier)
     *
     * @final
     */
    protected string $uid;

    /**
     * Page content file
     */
    protected ?ContentFile $contentFile = null;

    /**
     * Frontmatter of the content file, which always has a status
     *
     * @var array<string, mixed>
     */
    protected array $frontmatter = [];

    /**
     * Page last modified time
     *
     * @final
     */
    protected int $lastModifiedTime;

    /**
     * Page template
     */
    protected Template $template;

    /**
     * Available page languages
     */
    protected Languages $languages;

    /**
     * Current page language
     */
    protected ?Language $language = null;

    /**
     * Page metadata
     *
     * @final
     */
    protected MetadataCollection $metadata;

    /**
     * Page files
     *
     * @final
     */
    protected FileCollection $files;

    /**
     * Page HTTP response status
     *
     * @final
     */
    protected ResponseStatus $responseStatus;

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
     * Whether the page has been loaded
     */
    protected bool $loaded = false;

    /**
     * Whether the page is being rendered
     */
    private bool $rendering = false;

    /**
     * @param array<string, mixed> $data
     * @param Pages|null           $pages   Pages which the page belongs to, or `null` for the ones of the application
     * @param PageContent|null     $content Content read by `Pages`, or `null` if the page is new
     */
    public function __construct(
        array $data,
        ?App $app = null,
        protected ?Pages $pages = null,
        ?array $content = null,
    ) {
        if ($app !== null) {
            $this->app = $app;
        }

        $this->load($data, $content);
    }

    public function __toString(): string
    {
        return (string) ($this->title() ?? $this->slug());
    }

    public static function defaults(): array
    {
        return [
            'status'         => self::PAGE_STATUS_PUBLISHED,
            'publishDate'    => null,
            'unpublishDate'  => null,
            'routable'       => true,
            'listed'         => true,
            'cacheable'      => true,
            'routes'         => [],
            'headers'        => [],
            'responseStatus' => 200,
            'metadata'       => [],
            'taxonomy'       => [],
            'content'        => '',
        ];
    }

    /**
     * Get the site
     */
    #[Getter]
    public function site(): Site
    {
        return $this->app()->site();
    }

    /**
     * Save the page, moving its files if needed
     *
     * @param string|null $language Code of the language to save the page in, or `null` for the one of the page
     *
     * @throws InvalidValueException If the language is invalid or a page with the same route already exists
     * @throws ValidationException   If a modified value, or any value if the page is new, is not valid
     *
     * @see Pages::save()
     */
    public function save(?string $language = null): void
    {
        $this->pages()->save($this, $language);
    }

    /**
     * Duplicate the page with its files, only in the language it is saved in
     *
     * @param array<string, mixed> $with     Data to override in the duplicated page
     * @param string|null          $language Code of the language to save the page in, or `null` for the one of the page
     *
     * @throws RuntimeException      If the page is not duplicable
     * @throws InvalidValueException If the language is invalid or a page with the same route already exists
     *
     * @see Pages::duplicate()
     */
    public function duplicate(array $with = [], ?string $language = null): self
    {
        return $this->pages()->duplicate($this, $with, $language);
    }

    /**
     * Delete the page with its files
     *
     * @param bool $allLanguages Whether to delete the page in all the languages, instead of only in its own if there are more
     *
     * @throws RuntimeException If the page is not deletable
     *
     * @see Pages::delete()
     */
    public function delete(bool $allLanguages = false): void
    {
        $this->pages()->delete($this, $allLanguages);
    }

    /**
     * Render the page to a string
     *
     * @throws RenderingException    If the template cannot be rendered
     * @throws RenderingException    If the page is already being rendered
     * @throws PageNotFoundException If the controller of the template does not find what it needs and the error page cannot be displayed
     * @throws ResponseException     If the controller of the template returns a response
     */
    public function render(): string
    {
        if ($this->rendering) {
            throw new RenderingException(sprintf('Recursion in the rendering of the page "%s"', $this->route()));
        }

        $vars = [];
        $isCurrent = $this->isCurrent();

        $this->rendering = true;

        try {
            $this->app()->events()->dispatch(new PageRenderEvent($this, $vars));

            $vars = ['page' => $this, ...$vars];

            try {
                $controllerVars = $this->template()->loadController($vars);
            } catch (PageNotFoundException $e) {
                if (!$isCurrent || $this->isErrorPage()) {
                    throw $e;
                }

                return $this->site()->setCurrentPage($this->pages()->error())->render();
            }

            $currentPage = $this->site()->currentPage();

            // The controller, or a listener of the event, may have changed the current page
            return $isCurrent && $currentPage !== null && $currentPage !== $this
                ? $currentPage->render()
                : $this->template()->render($vars, $controllerVars);
        } finally {
            $this->rendering = false;
        }
    }

    /**
     * Get the page path
     */
    #[Getter]
    public function path(): ?string
    {
        return $this->path;
    }

    /**
     * Get the page relative path
     */
    #[Getter]
    public function relativePath(): ?string
    {
        return $this->relativePath;
    }

    /**
     * Get the page route
     */
    #[Getter]
    public function route(): ?string
    {
        return $this->route;
    }

    /**
     * Get the page canonical route, or `null` if it is not set
     */
    #[Getter]
    public function canonicalRoute(): ?string
    {
        $route = $this->rawValue('routes.canonical');

        return is_string($route) && $route !== '' ? Path::normalize(Str::wrap($route, '/')) : null;
    }

    /**
     * Return a URI relative to the page
     */
    public function uri(string $path = '', bool|string $includeLanguage = true): string
    {
        return $this->site()->uri(Path::join([$this->canonicalRoute() ?? (string) $this->route(), $path]), $includeLanguage);
    }

    /**
     * Get the page absolute URI
     */
    public function absoluteUri(string $path = '', bool|string $includeLanguage = true): string
    {
        return Uri::resolveRelative($this->uri($path, $includeLanguage), $this->app()->request()->absoluteUri());
    }

    /**
     * Get the page slug
     */
    #[Getter]
    public function slug(): ?string
    {
        return $this->slug;
    }

    /**
     * Get the page number
     */
    #[Getter]
    public function num(): ?int
    {
        if ($this->num !== null) {
            return $this->num;
        }

        preg_match(self::NUM_REGEX, basename($this->relativePath() ?? ''), $matches);
        return $this->num = isset($matches[1]) ? (int) $matches[1] : null;
    }

    /**
     * Get the page unique identifier
     */
    #[Getter]
    public function uid(): string
    {
        if (isset($this->uid)) {
            return $this->uid;
        }

        $id = $this->relativePath() ?: spl_object_hash($this);

        return $this->uid = Str::chunk(substr(hash('sha256', $id), 0, 32), 8, '-');
    }

    /**
     * Get the page icon
     */
    #[Getter]
    public function icon(): string
    {
        return $this->rawValue('icon') ?? $this->scheme()->options()->get('icon', 'page');
    }

    /**
     * Get the page content file
     */
    #[Getter]
    public function contentFile(): ?ContentFile
    {
        return $this->contentFile;
    }

    /**
     * Get the page template
     */
    #[Getter]
    public function template(): Template
    {
        return $this->template;
    }

    /**
     * Get the page last modified time
     */
    #[Getter]
    public function lastModifiedTime(): ?int
    {
        if ($this->path === null) {
            return null;
        }

        $lastModifiedTime = $this->contentFile() !== null
            ? $this->contentFile()->lastModifiedTime()
            : FileSystem::lastModifiedTime($this->path);

        return $this->lastModifiedTime ??= $lastModifiedTime;
    }

    /**
     * Get the page language
     */
    #[Getter]
    public function language(): ?Language
    {
        return $this->language;
    }

    /**
     * Get the page languages
     */
    #[Getter]
    public function languages(): Languages
    {
        return $this->languages;
    }

    /**
     * Get the page metadata
     */
    #[Getter]
    public function metadata(): MetadataCollection
    {
        if (isset($this->metadata)) {
            return $this->metadata;
        }

        $metadata = $this->site()->metadata()->clone();

        $defaults = Arr::reject($this->scheme()->defaultValues(), static fn(mixed $value): bool => $value === null);
        $metadata->setMultiple(Arr::undot($defaults)['metadata'] ?? []);
        $metadata->setMultiple($this->rawValue('metadata') ?? []);

        return $this->metadata = $metadata;
    }

    /**
     * Get the page taxonomy
     *
     * @return array<string, list<string>>
     *
     * @since 2.2.0
     */
    #[Getter]
    public function taxonomy(): array
    {
        return $this->rawValue('taxonomy') ?? [];
    }

    /**
     * Get the page HTTP response status
     */
    #[Getter]
    public function responseStatus(): ResponseStatus
    {
        if (isset($this->responseStatus)) {
            return $this->responseStatus;
        }

        // Normalize response status
        $this->responseStatus = ResponseStatus::fromCode((int) ($this->rawValue('responseStatus') ?? ResponseStatus::OK->code()));

        // Get a default 404 Not Found status for the error page
        if ($this->responseStatus === ResponseStatus::OK && $this->isErrorPage()) {
            $this->responseStatus = ResponseStatus::NotFound;
        }

        return $this->responseStatus;
    }

    /**
     * Get the page files
     */
    #[Getter]
    public function files(): FileCollection
    {
        if (isset($this->files)) {
            return $this->files;
        }

        if ($this->path === null) {
            return $this->files = new FileCollection();
        }

        return $this->files = $this->app()->getService(FileFactory::class)
            ->makeFromDirectory($this->path, $this->app()->config()->getString('system.pages.content.extension'));
    }

    /**
     * Get all the page images
     */
    #[Getter(export: false)]
    public function images(): FileCollection
    {
        return $this->files()->filterBy('type', 'image');
    }

    /**
     * Get all the page videos
     */
    #[Getter(export: false)]
    public function videos(): FileCollection
    {
        return $this->files()->filterBy('type', 'video');
    }

    /**
     * Get all the page audio files
     *
     * @since 2.3.6
     */
    #[Getter(export: false)]
    public function audios(): FileCollection
    {
        return $this->files()->filterBy('type', 'audio');
    }

    /**
     * Get all the page media files (images, videos and audio files)
     */
    #[Getter(export: false)]
    public function media(): FileCollection
    {
        return $this->files()->filterBy('type', 'in', ['image', 'video', 'audio']);
    }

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

        $parentRoute = Path::dirname((string) $this->route());

        return $this->parent = $parentRoute !== '/' ? $this->pages()->find($parentRoute . '/') : null;
    }

    /**
     * Check if the page has a parent page
     */
    public function hasParent(): bool
    {
        return $this->parent() !== null;
    }

    /**
     * Check if the page is the parent of the given one
     */
    public function isParentOf(Page $page): bool
    {
        return $page->parent() === $this;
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
     * Check if the page is a child of the given one
     */
    public function isChildOf(Page $page): bool
    {
        return $this->parent() === $page;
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

        $descendants = [];

        foreach ($this->children() as $route => $child) {
            $descendants += [$route => $child, ...$child->descendants()->toArray()];
        }

        return $this->descendants = $this->app()->getService(PageCollectionFactory::class)->make($descendants);
    }

    /**
     * Check if the page has descendants
     */
    public function hasDescendants(): bool
    {
        return !$this->descendants()->isEmpty();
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
     * Check if the page has ancestors
     */
    public function hasAncestors(): bool
    {
        return !$this->ancestors()->isEmpty();
    }

    /**
     * Check if the page is an ancestor of the given one
     */
    public function isAncestorOf(Page $page): bool
    {
        return $page->isDescendantOf($this);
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
     * Check if the page has siblings
     */
    public function hasSiblings(): bool
    {
        return !$this->siblings()->isEmpty();
    }

    /**
     * Check if the page is a sibling of the given one
     */
    public function isSiblingOf(Page $page): bool
    {
        return $page->siblings()->contains($this);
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

        return $this->inclusiveSiblings = $this->parent()?->children() ?? $this->pages()->childrenOf(null);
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
     *
     * @throws RuntimeException If the page is not among its siblings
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
     * Check if the page has a content file
     */
    public function hasContentFile(): bool
    {
        return $this->contentFile !== null;
    }

    /**
     * Check if the page content data is empty
     */
    public function isEmpty(): bool
    {
        return  $this->contentFile === null || $this->contentFile->isEmpty();
    }

    /**
     * Get the name of the page status, as written in the content file
     */
    public function status(): string
    {
        $status = $this->rawValue('status');

        return is_string($status) ? $status : '';
    }

    /**
     * Check if the page is published at the moment
     *
     * Pages with an unknown status are not published, e.g. if the plugin which added it has been removed
     */
    #[Getter(export: false)]
    public function published(): bool
    {
        $pageStatuses = $this->app()->getService(PageStatuses::class);

        return $pageStatuses->isPublished($this->status(), $pageStatuses->schedule($this->rawValue('publishDate'), $this->rawValue('unpublishDate')));
    }

    /**
     * Check if the page is the index page
     */
    public function isIndexPage(): bool
    {
        return $this->route === Str::wrap($this->app()->config()->getString('system.pages.index'), '/');
    }

    /**
     * Check if the page is the error page
     */
    public function isErrorPage(): bool
    {
        return $this->route === Str::wrap($this->app()->config()->getString('system.pages.error'), '/');
    }

    /**
     * Check if the page is locked
     *
     * Only the index and error pages are locked
     *
     * @since 3.0.0
     */
    public function isLocked(): bool
    {
        return $this->isIndexPage() || $this->isErrorPage();
    }

    /**
     * Check if the page is the one being displayed
     */
    public function isCurrent(): bool
    {
        return $this->site()->currentPage() === $this;
    }

    /**
     * Check if the page scheme allows children
     *
     * @since 3.0.0
     */
    #[Getter(export: false)]
    public function allowsChildren(): bool
    {
        return $this->scheme()->options()->get('children') !== false;
    }

    /**
     * Check if the page can be reordered among its siblings
     *
     * Only pages with a number can be reordered, if allowed by both their scheme and the parent one
     *
     * @since 3.0.0
     */
    public function isOrderable(): bool
    {
        $levelOptions = ($this->parent() ?? $this->pages())->scheme()->options();

        return $this->num() !== null
            && $this->scheme()->options()->get('orderable', true)
            && $levelOptions->get('children.sort', []) === []
            && $levelOptions->get('children.orderable', true);
    }

    /**
     * Check if the page is deletable
     */
    public function isDeletable(): bool
    {
        // Subpages skipped because of an error are not among the children, but they would be deleted too
        return !$this->hasChildren() && !$this->isLocked() && !$this->hasSkippedChildren();
    }

    /**
     * Check if the page is duplicable
     *
     * @since 2.2.0
     */
    public function isDuplicable(): bool
    {
        return !$this->hasChildren();
    }

    /**
     * Get the frontmatter to write when saving the page
     *
     * @internal
     *
     * @since 3.0.0
     */
    public function toStoredData(): array
    {
        $data = [...parent::toStoredData(), 'status' => $this->status()];

        foreach (self::IGNORED_FIELD_NAMES as $name) {
            unset($data[$name]);
        }

        return $data;
    }

    /**
     * Consider the current values as saved
     *
     * @internal
     *
     * @since 3.0.0
     *
     * @param PageContent|null $content Content just written, or `null` if nothing has changed
     */
    public function markAsSaved(?array $content = null): void
    {
        $this->modified = [];

        if ($content === null) {
            return;
        }

        $this->language = $content['language'] !== null ? new Language($content['language']) : null;
        $this->data = [];

        $this->applyContent($content);

        // These values are determined again when needed
        unset(
            $this->files,
            $this->metadata,
            $this->responseStatus,
            $this->lastModifiedTime,
            $this->uid,
            $this->children,
            $this->descendants,
            $this->ancestors,
            $this->siblings,
            $this->inclusiveSiblings,
        );
    }

    /**
     * Load the page from the content read by `Pages`, if it is not new
     *
     * Data loading order (later sources override earlier ones):
     * 1. Data passed to constructor
     * 2. Content file frontmatter
     * 3. Transient runtime keys (content, slug, template, parent)
     *
     * Default values are not part of the data, they are used by `get()` in place of the missing ones
     *
     * No validation occurs during load to allow loading pages with invalid data.
     * Validation happens when saving through `Pages::save()`
     *
     * @param array<string, mixed> $data
     * @param PageContent|null     $content
     */
    protected function load(array $data, ?array $content): void
    {
        // The other values depend on the scheme, and so on the template
        $this->template = $this->resolveTemplate($data['template'] ?? $content['template'] ?? 'default');
        $this->scheme = $this->template->scheme();

        $this->setMultiple($data);

        if ($content !== null) {
            $this->modified = [];

            // The language may already be set, even if the page is not available in it yet
            $this->language ??= $content['language'] !== null ? new Language($content['language']) : null;
        }

        // The slug of new pages is obtained from the title
        $this->slug ??= Str::slug((string) ($this->data['title'] ?? '')) ?: 'page';

        $this->applyContent($content);

        $this->loaded = true;

        $this->app()->events()->dispatch(new PageLoadedEvent($this));
    }

    /**
     * Get the pages which the page belongs to
     */
    protected function pages(): Pages
    {
        return $this->pages ??= $this->app()->getService(Pages::class);
    }

    /**
     * Set the page slug
     *
     * @throws InvalidValueException If the slug is invalid or for index or error pages
     */
    #[Setter]
    protected function setSlug(string $slug): void
    {
        if (!$this->validateSlug($slug)) {
            throw new InvalidValueException('Invalid page slug', 'invalidSlug');
        }
        if ($slug === $this->slug) {
            return;
        }
        if ($this->isLocked()) {
            throw new InvalidValueException('Cannot change slug of index or error pages', 'indexOrErrorPageSlug');
        }
        $this->slug = $slug;
        $this->data['slug'] = $slug;
    }

    /**
     * Set the page number
     */
    #[Setter]
    protected function setNum(?int $num): void
    {
        $this->num = $num;
    }

    /**
     * Set the page parent
     *
     * Pages with an empty parent belong to the first level
     *
     * @throws InvalidValueException If the parent is invalid, is the page itself or one of its descendants
     */
    #[Setter]
    protected function setParent(self|string|null $parent): void
    {
        if ($parent === null || $parent === '') {
            $parent = null;
        } elseif (is_string($parent)) {
            $parent = $this->pages()->find($parent) ?? throw new InvalidValueException('Invalid parent', 'invalidParent');
        }
        if ($parent !== $this->parent() && $this->isLocked()) {
            throw new InvalidValueException('Cannot change parent of index or error pages', 'invalidParent');
        }
        if ($parent === $this || $parent?->isDescendantOf($this)) {
            throw new InvalidValueException('Cannot change parent to the page itself or one of its descendants', 'invalidParent');
        }
        $this->parent = $parent;
        $this->data['parent'] = $parent;
    }

    /**
     * Set the page template
     *
     * @throws InvalidValueException If the template is invalid
     */
    #[Setter]
    protected function setTemplate(Template|string $template): void
    {
        $this->template = $this->resolveTemplate($template);
        $this->scheme = $this->template->scheme();
        $this->data['template'] = $this->template;
    }

    /**
     * Set the page language
     *
     * The language determines the content file to load. To get the page in another language use `Pages::find()`
     *
     * @throws LogicException If the page is already loaded
     */
    #[Setter]
    protected function setLanguage(Language|string|null $language): void
    {
        if ($this->loaded) {
            throw new LogicException('Cannot change the language of a page already loaded');
        }

        $this->language = is_string($language) ? new Language($language) : $language;
    }

    /**
     * Set the page metadata, which are added to the ones of the site
     *
     * @since 2.2.0
     *
     * @param array<string, mixed>|MetadataCollection $metadata
     */
    #[Setter]
    protected function setMetadata(MetadataCollection|array $metadata): void
    {
        unset($this->metadata);

        $this->data['metadata'] = $metadata instanceof MetadataCollection
            ? Arr::map($metadata->toArray(), static fn(Metadata $metadata): string => $metadata->content())
            : $metadata;
    }

    /**
     * Set the page taxonomy
     *
     * @param array<mixed> $taxonomy
     *
     * @throws InvalidValueException If the taxonomy is not an array of lists of strings by name
     *
     * @since 2.2.0
     */
    #[Setter]
    protected function setTaxonomy(array $taxonomy): void
    {
        if (!array_all($taxonomy, fn($terms, $taxonomyName) => is_string($taxonomyName)
            && is_array($terms) && array_all($terms, fn($term) => is_string($term)))) {
            throw new InvalidValueException('Invalid taxonomy format');
        }
        $this->data['taxonomy'] = $taxonomy;
    }

    /**
     * Set the page HTTP response status
     *
     * @since 2.2.0
     */
    #[Setter]
    protected function setResponseStatus(ResponseStatus|int|null $responseStatus): void
    {
        if ($responseStatus === null) {
            // The default response status is restored, so that it is resolved again (e.g. as Not Found for the error page)
            unset($this->responseStatus, $this->data['responseStatus']);
            return;
        }

        if (is_int($responseStatus)) {
            $responseStatus = ResponseStatus::fromCode($responseStatus);
        }

        $this->responseStatus = $responseStatus;
        $this->data['responseStatus'] = $responseStatus->code();
    }

    /**
     * Validate a page slug
     */
    protected function validateSlug(string $slug): bool
    {
        return (bool) preg_match(self::SLUG_REGEX, $slug);
    }

    /**
     * Resolve a template from a string or Template instance
     *
     * @throws InvalidValueException If the template does not exist
     */
    protected function resolveTemplate(string|Template $template): Template
    {
        if (is_string($template)) {
            return $this->app()->templates()->get($template)
                ?? throw new InvalidValueException(sprintf('Invalid page template "%s"', $template), 'invalidTemplate');
        }

        return $template;
    }

    /**
     * Set the position, the file, the languages and the data of the page from the given content
     *
     * @param PageContent|null $content Content read by `Pages`, or `null` if the page is new
     */
    private function applyContent(?array $content): void
    {
        if ($content !== null) {
            $this->path = $content['path'];
            $this->relativePath = $content['relativePath'];
            $this->route = $content['route'];
            $this->slug = $content['slug'];
            $this->contentFile = $content['contentFile'];
            $this->frontmatter = $content['frontmatter'];
        }

        $available = $content['languages'] ?? [];
        $languages = $this->app()->languages();

        $this->languages = new Languages([
            'available' => $available,
            'default'   => in_array((string) $languages->default(), $available, true) ? $languages->default() : null,
            'current'   => $this->language,
            'requested' => $languages->requested(),
            'preferred' => $languages->preferred(),
        ]);

        $this->data = Arr::override(Arr::undot($this->data), [
            ...$this->frontmatter,
            'content'  => $this->contentFile?->content() ?? $this->data['content'] ?? '',
            'slug'     => $this->slug,
            'template' => $this->template,
            'parent'   => $this->parent(),
        ]);
    }

    /**
     * Check if any of the subpages has been skipped because its content file is not valid
     */
    private function hasSkippedChildren(): bool
    {
        $path = $this->path;

        return $path !== null && array_any(
            array_keys($this->pages()->errors()),
            static fn(string $file): bool => str_starts_with($file, $path),
        );
    }
}
