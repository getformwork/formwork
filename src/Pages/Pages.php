<?php

namespace Formwork\Pages;

use Closure;
use Formwork\Config\Config;
use Formwork\Content\ContentType;
use Formwork\Content\Criteria;
use Formwork\Content\Query;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Languages\Languages;
use Formwork\Pages\Events\PageAfterDeleteEvent;
use Formwork\Pages\Events\PageAfterDuplicateEvent;
use Formwork\Pages\Events\PageAfterSaveEvent;
use Formwork\Pages\Events\PageBeforeDeleteEvent;
use Formwork\Pages\Events\PageBeforeDuplicateEvent;
use Formwork\Pages\Events\PageBeforeSaveEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Templates\Templates;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\Date;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * Pages in a content directory
 *
 * The id of a page is its route, e.g. `/blog/hello-world/`, so it changes when the page is moved.
 *
 * Queries work on the frontmatter of the content files in the current language, with the default values of the pages in
 * place of the missing ones, along with `content` and the keys in `Pages::PAGE_KEYS`.
 *
 * @since 3.0.0
 *
 * @extends ContentType<Page, PageCollection>
 */
final class Pages extends ContentType
{
    /**
     * Keys obtained from the path of the page, which are the same in all the languages
     */
    private const array PATH_KEYS = ['relativePath', 'route', 'parent', 'slug', 'num'];

    /**
     * Keys which are not read from the frontmatter
     */
    private const array PAGE_KEYS = [...self::PATH_KEYS, 'template', 'language', 'lastModifiedTime'];

    /**
     * Methods of the pages which can be used as fields in queries
     */
    private const array PAGE_METHODS = ['isPublished', 'allowsChildren'];

    /**
     * Keys which `isPublished` depends on
     */
    private const array STATUS_KEYS = ['status', 'publishDate', 'unpublishDate'];

    /**
     * Pages already created by path
     *
     * @var array<string, Page>
     */
    private array $pages = [];

    /**
     * Fields used to compare the values by template and name, or `null` if the scheme does not have them
     *
     * @var array<string, array<string, Field|null>>
     */
    private array $fields = [];

    /**
     * Time from which `isPublished` changes for any of the pages read, if any
     */
    private ?int $nextStatusChange = null;

    /**
     * Files of the pages
     */
    private readonly PagesStore $store;

    /**
     * @param string $path Path of the content directory
     */
    public function __construct(
        string $name,
        string $path,
        private readonly Config $config,
        private readonly Languages $languages,
        private readonly Templates $templates,
        private readonly Schemes $schemes,
        private readonly PageFactory $pageFactory,
        private readonly PageCollectionFactory $pageCollectionFactory,
        private readonly PaginationFactory $paginationFactory,
        private readonly PageStatuses $pageStatuses,
        private readonly EventDispatcher $eventDispatcher,
        ?CacheInterface $cache = null,
    ) {
        parent::__construct($name, $cache);

        $this->store = new PagesStore($path, $config->getString('system.pages.content.extension'), $templates);
    }

    /**
     * Get a page by route, or return `null` if it does not exist
     *
     * The route `/` is the one of the index page. Pages in directories starting with `_` or without a content file
     * are found, even if they are not listed
     */
    public function find(string $id): ?Page
    {
        $path = $this->store->find($id === '/' ? $this->config->getString('system.pages.index') : $id);

        return $path !== null ? $this->at($path) : null;
    }

    /**
     * Get the page which responds to a route, or `null` if there is none
     *
     * It can be the route of the page, or one of those defined by the page with `routes.canonical` and `routes.aliases`.
     * If more pages have the same one, actual routes come first, then the canonical ones
     *
     * @since 3.0.0
     */
    public function resolve(string $route): ?Page
    {
        if (($page = $this->find($route)) !== null) {
            return $page;
        }

        $id = $this->definedRoutes()[self::normalizeRoute($route) ?? ''] ?? null;

        return $id !== null ? $this->find($id) : null;
    }

    /**
     * Get a route with leading and trailing slashes, or `null` if it is empty or not valid
     *
     * @internal
     */
    public static function normalizeRoute(mixed $route): ?string
    {
        return is_string($route) && $route !== '' ? Path::normalize(Str::wrap(rawurldecode($route), '/')) : null;
    }

    /**
     * Get the index page
     *
     * @throws PageNotFoundException If the index page cannot be found
     */
    public function index(): Page
    {
        return $this->find('/') ?? throw new PageNotFoundException('Index page not found');
    }

    /**
     * Get the error page
     *
     * @throws PageNotFoundException If the error page cannot be found
     */
    public function error(): Page
    {
        return $this->find($this->config->getString('system.pages.error')) ?? throw new PageNotFoundException('Error page not found');
    }

    /**
     * Get the pages of the first level, sorted as defined by the scheme of the content type
     */
    public function topLevel(): PageCollection
    {
        return $this->childrenOf(null);
    }

    /**
     * Return whether the scheme defines the order of the pages of the first level with the `children.sort` option
     */
    public function hasSortedTopLevel(): bool
    {
        return $this->scheme()->options()->get('children.sort', []) !== [];
    }

    /**
     * Return whether the scheme allows the pages of the first level to be reordered by the users
     */
    public function hasOrderableTopLevel(): bool
    {
        return !$this->hasSortedTopLevel() && $this->scheme()->options()->get('children.orderable', true);
    }

    /**
     * Get the scheme with the options of the first level, which are the same a page has for its children
     */
    public function scheme(): Scheme
    {
        return $this->schemes->get("content.{$this->name()}");
    }

    /**
     * Get the labels of the statuses which can be given to the pages, by name
     *
     * @return array<string, string>
     */
    public function availableStatuses(): array
    {
        $names = $this->pageStatuses->names();

        return array_combine($names, Arr::map($names, static fn(string $name): string => "{{page.status.{$name}}}"));
    }

    /**
     * Get the path of the content directory
     */
    public function path(): string
    {
        return $this->store->directory(DIRECTORY_SEPARATOR);
    }

    /**
     * Get the last modified time of the content directory, which is updated every time a page is saved
     */
    public function lastModifiedTime(): int
    {
        return FileSystem::lastModifiedTime($this->path());
    }

    /**
     * Return whether any of the pages has been modified since the given time
     */
    public function modifiedSince(int $time): bool
    {
        return FileSystem::directoryModifiedSince($this->path(), $time);
    }

    /**
     * Get all the pages, without reading their data twice as a query would do
     */
    public function all(): PageCollection
    {
        return $this->under(DIRECTORY_SEPARATOR, recursive: true);
    }

    /**
     * Create a query on the children of a page, or on the pages of the first level, sorted as `$page->children()`
     *
     * Unlike this, only the pages which are requested are created
     *
     * @throws UnexpectedValueException If the direction of sorting is invalid
     *
     * @return Query<Page, PageCollection>
     */
    public function queryChildren(?Page $page = null): Query
    {
        $query = $this->where('parent', $page?->route() ?? '/');

        foreach ($this->childrenSort($page) as $field => $direction) {
            $query = $query->sortBy($field, $direction);
        }

        return $query;
    }

    /**
     * Get a page of the results of a query, creating only its pages
     *
     * @param Query<Page, PageCollection> $query
     * @param int                         $length      Number of pages per page
     * @param int                         $currentPage Current page number
     *
     * @see PageCollection::paginate()
     */
    public function paginate(Query $query, int $length, int $currentPage): PageCollection
    {
        // All the paths are requested at once, so that the cached result is the same for any page number
        $paths = $query->select('relativePath');

        $pagination = $this->paginationFactory->make($paths, $length, $currentPage);
        $paths = $paths->slice($pagination->offset(), $pagination->length());

        return $this->createCollection(array_column($paths->toArray(), 'relativePath'))->withPagination($pagination);
    }

    /**
     * Get only the pages of a query having the specified taxonomy terms
     *
     * @param Query<Page, PageCollection> $query
     * @param array<string, list<string>> $taxonomy Taxonomy terms to filter by
     * @param bool                        $slug     Whether the provided terms are slugs
     *
     * @see PageCollection::havingTaxonomy()
     *
     * @return Query<Page, PageCollection>
     */
    public function havingTaxonomy(Query $query, array $taxonomy, bool $slug = false): Query
    {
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
     * Save a page, moving its files if needed
     *
     * @param string|null $language Code of the language to save the page in, or `null` for the one of the page
     *
     * @throws InvalidValueException If the language is invalid or a page with the same route already exists
     * @throws ValidationException   If a modified value, or any value if the page is new, is not valid
     */
    public function save(Page $page, ?string $language = null): void
    {
        $this->eventDispatcher->dispatch(new PageBeforeSaveEvent($page));

        $this->write($page, $language);

        $this->eventDispatcher->dispatch(new PageAfterSaveEvent($page));
    }

    /**
     * Duplicate a page with its files, only in the language it is saved in
     *
     * @param array<string, mixed> $with     Data to override in the duplicated page
     * @param string|null          $language Code of the language to save the page in, or `null` for the one of the page
     *
     * @throws RuntimeException      If the page is not duplicable
     * @throws InvalidValueException If the language is invalid or a page with the same route already exists
     */
    public function duplicate(Page $page, array $with = [], ?string $language = null): Page
    {
        if (!$page->isDuplicable()) {
            throw new RuntimeException('Cannot duplicate a non-duplicable page');
        }

        $this->eventDispatcher->dispatch(new PageBeforeDuplicateEvent($page, $with));

        $duplicatePage = clone $page;

        $duplicatePage->setMultiple([
            'path'   => null,
            'routes' => [],
            'num'    => null,
            'slug'   => $this->copySlug($page),
            ...$with,
        ]);

        $this->write($duplicatePage, $language, $page);

        $this->eventDispatcher->dispatch(new PageAfterDuplicateEvent($page, $duplicatePage));

        return $duplicatePage;
    }

    /**
     * Delete a page with its files
     *
     * @param bool $allLanguages Whether to delete the page in all the languages, instead of only in its own if there are more
     *
     * @throws RuntimeException If the page is not deletable
     */
    public function delete(Page $page, bool $allLanguages = false): void
    {
        if (!$page->isDeletable()) {
            throw new RuntimeException('Cannot delete a non-deletable page');
        }

        $this->eventDispatcher->dispatch(new PageBeforeDeleteEvent($page));

        if ($page->relativePath() !== null) {
            $onlyLanguage = !$allLanguages && $page->contentFile() !== null && $page->languages()->available()->count() > 1;

            $this->store->delete($page->relativePath(), $onlyLanguage ? $page->contentFile()->name() : null);
        }

        $this->eventDispatcher->dispatch(new PageAfterDeleteEvent($page));
    }

    /**
     * Get the page with the given path relative to the content directory, always returning the same instance
     *
     * A page has the content of a single language, so it takes the place of the one already created in another language
     *
     * @internal
     *
     * @param string|null $language Code of the language, or `null` for the page already created or the current language
     */
    public function at(string $path, ?string $language = null): Page
    {
        $page = $this->pages[$path] ?? null;

        // The page may have been moved after being created
        if ($page?->relativePath() !== $path || ($language !== null && (string) $page->language() !== $language)) {
            $page = $this->create($path, $language);
        }

        return $this->pages[$path] = $page;
    }

    /**
     * Get the pages under the given path relative to the content directory, reading only its subdirectories
     *
     * @internal
     */
    public function under(string $path, bool $recursive = false): PageCollection
    {
        return $this->createCollection($this->store->list($path, $recursive));
    }

    /**
     * Get the children of an existing page, or the pages of the first level, sorted as defined by the respective scheme
     *
     * Without the `children.sort` option pages are in the order of their directories
     *
     * @internal
     *
     * @throws UnexpectedValueException If the direction of sorting is invalid
     */
    public function childrenOf(?Page $page): PageCollection
    {
        $pageCollection = $this->under($page?->relativePath() ?? DIRECTORY_SEPARATOR);

        // Sorting is stable, so the first criterion must be the last to be applied
        foreach (array_reverse($this->childrenSort($page)) as $key => $direction) {
            $values = Arr::map($pageCollection->toArray(), fn(Page $page): mixed => $page->sortValue($key));

            $pageCollection = $pageCollection->sort(
                direction: $direction,
                type: array_all($values, fn(mixed $value): bool => is_int($value)) ? SORT_NUMERIC : SORT_NATURAL,
                sortBy: $values,
            );
        }

        return $pageCollection;
    }

    /**
     * Read the content which a page is loaded from
     *
     * @internal
     *
     * @param string|null $language Preferred language. If not available, the first one is used
     *
     * @return array{language: string|null, languages: list<string>, template: string, contentFile: ContentFile|null}
     */
    public function readContent(string $path, ?string $language): array
    {
        return $this->store->read($path, $language);
    }

    /**
     * Get the frontmatter of a content file, with the keys used before Formwork 3.0 replaced by the current ones
     *
     * It always has a status. When this is missing it depends on `published` and on the dates as it did before, so that
     * no draft or scheduled page is published by mistake
     *
     * @internal
     *
     * @return array<string, mixed>
     */
    public function frontmatterOf(ContentFile $contentFile, ?Scheme $scheme): array
    {
        $frontmatter = $contentFile->frontmatter();

        if (array_key_exists('canonicalRoute', $frontmatter) && !array_key_exists('routes', $frontmatter)) {
            $frontmatter = $this->replaceKey($frontmatter, 'canonicalRoute', 'routes', ['canonical' => $frontmatter['canonicalRoute']]);
        }

        if (array_key_exists('status', $frontmatter)) {
            return $frontmatter;
        }

        $published = array_key_exists('published', $frontmatter)
            ? $frontmatter['published'] ?? false
            : $scheme?->defaultValues()['published'] ?? null;

        $status = match (true) {
            $published === null              => $this->defaultValues($scheme)['status'] ?? Page::PAGE_STATUS_PUBLISHED,
            Constraint::isTruthy($published) => Page::PAGE_STATUS_PUBLISHED,
            default                          => Page::PAGE_STATUS_DRAFT,
        };

        if (
            $status === Page::PAGE_STATUS_PUBLISHED
            && $this->schedule($frontmatter['publishDate'] ?? null, $frontmatter['unpublishDate'] ?? null)->isNeeded(time())
        ) {
            $status = Page::PAGE_STATUS_SCHEDULED;
        }

        return array_key_exists('published', $frontmatter)
            ? $this->replaceKey($frontmatter, 'published', 'status', $status)
            : [...$frontmatter, 'status' => $status];
    }

    /**
     * Get the first time from which a scheduled page is published or no longer published, if any
     *
     * @internal
     */
    public function nextScheduledChange(): ?int
    {
        $nextChange = null;

        foreach ($this->where('status', Page::PAGE_STATUS_SCHEDULED)->select('publishDate', 'unpublishDate') as $dates) {
            $change = $this->schedule($dates['publishDate'], $dates['unpublishDate'])->nextChange(time());
            $nextChange = min($change ?? $nextChange, $nextChange ?? $change);
        }

        return $nextChange;
    }

    /**
     * Get the schedule of a page with the given dates
     *
     * @internal
     */
    public function schedule(mixed $publishDate, mixed $unpublishDate): PageSchedule
    {
        return new PageSchedule($publishDate, $unpublishDate, $this->dateFormats());
    }

    /**
     * @internal
     */
    public function revision(): ?string
    {
        return $this->store->revision();
    }

    /**
     * @internal
     */
    public function collect(Query $query): PageCollection
    {
        return $this->createCollection(array_column($query->select('relativePath')->toArray(), 'relativePath'));
    }

    /**
     * The position of the pages is the same in all the languages, while the other values depend on the schemes too
     *
     * @internal
     */
    public function context(array $fields): array
    {
        $context = ['path' => $this->path()];

        $fields = array_diff($fields, self::PATH_KEYS);

        if ($fields === []) {
            return $context;
        }

        $context['language'] = $this->language();

        if (in_array('isPublished', $fields, true)) {
            $fields = [...$fields, ...self::STATUS_KEYS];
            $context['statuses'] = Arr::map($this->pageStatuses->names(), fn(string $name): array => [$name, $this->pageStatuses->get($name)?->isPublished()]);
        }

        $names = array_values(array_unique(array_diff($fields, self::PAGE_KEYS, self::PAGE_METHODS)));

        if ($names !== []) {
            $context['dates'] = [...$this->dateFormats(), date_default_timezone_get()];
        }

        foreach ($this->templates->keys() as $template) {
            $template = (string) $template;
            $scheme = $this->templateScheme($template);

            if ($scheme === null) {
                continue;
            }

            if (in_array('allowsChildren', $fields, true)) {
                $context['templates'][$template]['children'] = $scheme->options()->get('children');
            }

            if ($names === []) {
                continue;
            }

            $defaults = $this->defaultValues($scheme);

            if (in_array('*', $names, true)) {
                $context['templates'][$template]['defaults'] = $defaults;
                continue;
            }

            foreach ($names as $name) {
                $field = $this->field($template, $name);
                $context['templates'][$template][$name] = [$field !== null ? $field::class : null, Arr::get($defaults, $name)];
            }
        }

        return $context;
    }

    /**
     * The values given by the methods of the pages are asked to the pages themselves, creating only the needed ones
     *
     * @internal
     */
    public function value(array $item, string $field): mixed
    {
        if (!in_array($field, self::PAGE_METHODS, true)) {
            return parent::value($item, $field);
        }

        // The pages already created may be in another language or have changes not saved yet
        $page = $this->create($item['relativePath'], $item['language']);

        return match ($field) {
            'isPublished'    => $page->isPublished(),
            'allowsChildren' => $page->allowsChildren(),
        };
    }

    /**
     * Values are compared as defined by the type of their field in the scheme of the page
     *
     * @internal
     */
    public function comparable(array $item, string $field, mixed $value): mixed
    {
        if (in_array($field, [...self::PAGE_KEYS, ...self::PAGE_METHODS], true)) {
            return $value;
        }

        $schemeField = $this->field($item['template'], $field);

        return $schemeField !== null ? $schemeField->toComparable($value) : $value;
    }

    /**
     * @internal
     */
    public function sortValue(array $item, string $field): mixed
    {
        return $field === 'publishDate'
            ? $this->publishTime($item['publishDate'] ?? null) ?? $item['lastModifiedTime']
            : parent::sortValue($item, $field);
    }

    /**
     * Get the timestamp of a publish date, or `null` if it is missing or cannot be parsed
     *
     * @internal
     */
    public function publishTime(mixed $publishDate): ?int
    {
        // Integers are accepted as timestamps, since YAML parses unquoted dates as such
        if (is_int($publishDate)) {
            return $publishDate;
        }

        if (!is_string($publishDate) || $publishDate === '') {
            return null;
        }

        try {
            return Date::toTimestamp($publishDate, $this->dateFormats());
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @internal
     */
    public function expiration(array $fields): ?int
    {
        return array_intersect(['isPublished', 'status', '*'], $fields) !== [] ? $this->nextStatusChange : null;
    }

    /**
     * Pages are sorted by path
     */
    protected function read(): iterable
    {
        $now = time();
        $language = $this->language();
        $defaults = [];

        $this->nextStatusChange = null;

        foreach ($this->store->list() as $path) {
            ['contentFile' => $contentFile, 'template' => $template, 'language' => $pageLanguage] = $this->store->read($path, $language);

            // Files without a frontmatter are not pages, and other ones may have been deleted in the meantime
            if ($contentFile === null) {
                continue;
            }

            $scheme = $this->templateScheme($template);
            $defaults[$template] ??= $this->defaultValues($scheme);

            $item = [
                ...Arr::override($defaults[$template], $this->frontmatterOf($contentFile, $scheme)),
                ...$this->store->describe($path),
                'template'         => $template,
                'language'         => $pageLanguage,
                'lastModifiedTime' => $contentFile->lastModifiedTime(),
                'content'          => $contentFile->content(),
            ];

            if ($item['status'] === Page::PAGE_STATUS_SCHEDULED) {
                $change = $this->schedule($item['publishDate'] ?? null, $item['unpublishDate'] ?? null)->nextChange($now);
                $this->nextStatusChange = min($change ?? $this->nextStatusChange, $this->nextStatusChange ?? $change);
            }

            yield $item['route'] => $item;
        }
    }

    /**
     * Get the fields used to sort the children of a page, or the pages of the first level, as defined by the respective scheme
     *
     * @throws UnexpectedValueException If the direction of sorting is invalid
     *
     * @return array<string, \SORT_ASC|\SORT_DESC>
     */
    private function childrenSort(?Page $page): array
    {
        $sort = [];

        foreach (($page?->scheme() ?? $this->scheme())->options()->get('children.sort', []) as $field => $direction) {
            $sort[$field] = match ($direction) {
                'asc'   => SORT_ASC,
                'desc'  => SORT_DESC,
                default => throw new UnexpectedValueException(sprintf('Invalid direction for the option "children.sort.%s", "asc" or "desc" expected', $field)),
            };
        }

        return $sort;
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

        foreach ($this->query()->select('template', 'taxonomy') as $page) {
            foreach ((array) $this->comparable($page, "taxonomy.{$taxonomy}", $page['taxonomy'][$taxonomy] ?? []) as $term) {
                if (is_string($term) && !isset($terms[$term]) && in_array(Str::slug($term), $slugs, true)) {
                    $terms[$term] = $term;
                }
            }
        }

        return array_values($terms);
    }

    /**
     * Get the scheme of the pages with the given template
     */
    private function templateScheme(string $template): ?Scheme
    {
        return $this->schemes->has("pages.{$template}") ? $this->schemes->get("pages.{$template}") : null;
    }

    /**
     * Get the default values of the pages with the given scheme, without the ones which cannot be used in queries
     *
     * @return array<string, mixed>
     */
    private function defaultValues(?Scheme $scheme): array
    {
        return $scheme === null ? [] : $this->withoutObjects(Page::defaultValuesFor($scheme));
    }

    /**
     * Get a field of the pages with the given template
     */
    private function field(string $template, string $name): ?Field
    {
        if (!array_key_exists($name, $this->fields[$template] ?? [])) {
            $scheme = $this->templateScheme($template);
            $this->fields[$template][$name] = $scheme?->hasField($name) ? $scheme->field($name, new FieldCollection()) : null;
        }

        return $this->fields[$template][$name];
    }

    /**
     * Write the content of a page and update it accordingly, only if something has changed
     *
     * @param Page|null $source Page the given one is a copy of
     */
    private function write(Page $page, ?string $language, ?Page $source = null): void
    {
        $parent = $page->parent();
        $from = $page->relativePath();
        $language ??= $page->language()?->code();

        if ($parent !== null && $parent->relativePath() === null) {
            throw new UnexpectedValueException('Cannot save a page before its parent');
        }

        if ($language !== null && !$this->languages->available()->has($language)) {
            throw new InvalidValueException('Invalid page language', 'invalidLanguage');
        }

        // Copies can have the same wrong values as the original page
        $frontmatter = $page->dataToSave(isNew: $from === null && $source === null);
        $content = str_replace("\r\n", "\n", $page->data()['content']);

        $page->set('num', $this->numberOf($page));

        $directory = ($page->num() !== null ? "{$page->num()}-" : '') . $page->slug();
        $path = FileSystem::joinPaths($parent?->relativePath() ?? DIRECTORY_SEPARATOR, $directory, DIRECTORY_SEPARATOR);

        // The route is checked here since both the parent and the slug may have changed
        $existingPage = $this->find(($parent?->route() ?? '/') . $page->slug() . '/');

        if ($existingPage !== null && $existingPage->relativePath() !== $from) {
            throw new InvalidValueException('A page with the same route already exists', 'alreadyExists');
        }

        $contentFile = $page->contentFile();

        if (
            $path === $from
            && $contentFile !== null
            && $page->template()->name() === Str::before($contentFile->name(), '.')
            && $language === $page->language()?->code()
            && $frontmatter === $this->frontmatterOf($contentFile, $page->scheme())
            && $content === $contentFile->content()
        ) {
            $page->markAsSaved();
            return;
        }

        $previousRoutes = $contentFile !== null ? $this->frontmatterOf($contentFile, $page->scheme())['routes'] ?? [] : [];

        // The routes defined by the other pages are read in the current language
        if (($frontmatter['routes'] ?? []) !== $previousRoutes && in_array($language, [null, $this->language()], true)) {
            $this->checkDefinedRoutes((array) ($frontmatter['routes'] ?? []), $from);
        }

        $this->store->write($path, $page->template()->name(), $language, $frontmatter, $content, $from);

        if ($source?->relativePath() !== null) {
            $this->store->copyFiles($source->relativePath(), $path);
        }

        $page->markAsSaved($this->store->directory($path), $this->store->read($path, $language));
    }

    /**
     * Get the routes defined by the pages in addition to their own, with the ids of the pages
     *
     * @return array<string, string>
     */
    private function definedRoutes(): array
    {
        $isDefined = static fn(string $field): Closure => static fn(Criteria $criteria): Criteria => $criteria
            ->where($field, '!=', null)
            ->where($field, '!=', '')
            ->where($field, '!=', []);

        $canonicalRoutes = [];
        $aliases = [];

        // All of them are requested at once, so that wrong routes do not fill the cache
        foreach ($this->where($isDefined('routes.canonical'))->orWhere($isDefined('routes.aliases'))->select('route', 'routes.canonical', 'routes.aliases') as $routes) {
            $canonicalRoutes[self::normalizeRoute($routes['routes.canonical']) ?? ''] ??= $routes['route'];

            foreach ((array) $routes['routes.aliases'] as $alias) {
                $aliases[self::normalizeRoute($alias) ?? ''] ??= $routes['route'];
            }
        }

        $definedRoutes = [...$aliases, ...$canonicalRoutes];
        unset($definedRoutes['']);

        return $definedRoutes;
    }

    /**
     * Ensure that no other page responds to the routes defined by a page
     *
     * @param array<mixed> $routes
     * @param string|null  $path   Current path of the page, or `null` if it is new
     *
     * @throws InvalidValueException If a route is already used
     */
    private function checkDefinedRoutes(array $routes, ?string $path): void
    {
        foreach ([$routes['canonical'] ?? null, ...(array) ($routes['aliases'] ?? [])] as $route) {
            $page = self::normalizeRoute($route) !== null ? $this->resolve($route) : null;

            if ($page !== null && $page->relativePath() !== $path) {
                throw new InvalidValueException(sprintf('The route "%s" is already used by the page "%s"', $route, $page->route()), 'routeAlreadyUsed');
            }
        }
    }

    /**
     * Replace a key of an array, leaving it in the same position
     *
     * @param array<string, mixed> $array
     *
     * @return array<string, mixed>
     */
    private function replaceKey(array $array, string $key, string $newKey, mixed $value): array
    {
        $keys = Arr::map(array_keys($array), static fn(string $name): string => $name === $key ? $newKey : $name);

        return array_combine($keys, [...$array, $key => $value]);
    }

    /**
     * Get the number to save a page with
     *
     * New pages are put after their siblings, unless these are sorted by a scheme
     */
    private function numberOf(Page $page): ?int
    {
        $num = $page->num();

        if ($page->relativePath() === null) {
            $isSorted = $page->parent()?->hasSortedChildren() ?? $this->hasSortedTopLevel();
            $num = $isSorted ? null : $num ?? $this->nextNumber($page);
        }

        // Without a number, the one at the beginning of the slug would be read as such
        return $num ?? (preg_match(Page::NUM_REGEX, (string) $page->slug()) ? $this->nextNumber($page) : null);
    }

    /**
     * Get the number following the ones of the pages at the same level
     */
    private function nextNumber(Page $page): int
    {
        return 1 + (int) max([0, ...$this->siblingsOf($page)->everyItem()->num()->values()]);
    }

    /**
     * Get the pages with the same parent as the given one, which may be included
     *
     * They are always listed again, as the children of the parent may not include the ones added recently
     */
    private function siblingsOf(Page $page): PageCollection
    {
        return $this->under($page->parent()?->relativePath() ?? DIRECTORY_SEPARATOR);
    }

    /**
     * Get the first available slug for the copy of a page
     */
    private function copySlug(Page $page): string
    {
        $slug = "{$page->slug()}-copy";
        $counter = 1;

        $slugs = $this->siblingsOf($page)->everyItem()->slug();

        while ($slugs->contains($slug)) {
            $counter++;
            $slug = "{$page->slug()}-copy-{$counter}";
        }

        return $slug;
    }

    /**
     * Get the formats dates can be written in
     *
     * @return list<string>
     */
    private function dateFormats(): array
    {
        return [
            $this->config->getString('system.date.dateFormat'),
            $this->config->getString('system.date.datetimeFormat'),
        ];
    }

    /**
     * Create the page with the given path
     */
    private function create(string $path, ?string $language): Page
    {
        return $this->pageFactory->make(['path' => $this->store->directory($path), 'language' => $language], $this);
    }

    /**
     * Create the collection of the pages with the given paths
     *
     * @param array<string> $paths
     */
    private function createCollection(array $paths): PageCollection
    {
        $pages = [];

        foreach ($paths as $path) {
            $page = $this->at($path);

            // Files without a frontmatter are not pages, and other ones may have been deleted in the meantime
            if ($page->hasContentFile()) {
                $pages[$page->route() ?? ''] = $page;
            }
        }

        return $this->pageCollectionFactory->make($pages);
    }

    /**
     * Get the code of the current language
     */
    private function language(): ?string
    {
        return $this->languages->current()?->code();
    }
}
