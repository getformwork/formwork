<?php

namespace Formwork\Pages;

use Closure;
use Formwork\Collections\Criteria;
use Formwork\Config\Config;
use Formwork\Content\ContentType;
use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Languages\Languages;
use Formwork\Pages\Events\PageAfterDeleteEvent;
use Formwork\Pages\Events\PageAfterDuplicateEvent;
use Formwork\Pages\Events\PageAfterSaveEvent;
use Formwork\Pages\Events\PageBeforeDeleteEvent;
use Formwork\Pages\Events\PageBeforeDuplicateEvent;
use Formwork\Pages\Events\PageBeforeSaveEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Pages\Store\ContentFile;
use Formwork\Pages\Store\PagesStore;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Templates\Template;
use Formwork\Templates\Templates;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * Finds, saves, duplicates and deletes the pages in a content directory
 *
 * The ID of a page is its route, so it changes when the page is moved. Queries work on the content files in the
 * current language
 *
 * Pages whose content file is not valid, and their subpages, are skipped by collections and queries
 *
 * @since 3.0.0
 *
 * @phpstan-type PageContent array{
 *     path: string,
 *     relativePath: string,
 *     route: string,
 *     parent: string,
 *     slug: string,
 *     num: int|null,
 *     language: string|null,
 *     languages: list<string>,
 *     template: string,
 *     contentFile: ContentFile|null,
 *     frontmatter: array<string, mixed>
 * }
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
     * Keys computed from the other ones, with the same value as the methods of the pages
     */
    private const array COMPUTED_KEYS = ['published', 'allowsChildren'];

    /**
     * Pages already created by path
     *
     * @var array<string, Page>
     */
    private array $created = [];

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
        Schemes $schemes,
        private readonly PageCollectionFactory $pageCollectionFactory,
        private readonly PaginationFactory $paginationFactory,
        private readonly PageStatuses $pageStatuses,
        private readonly EventDispatcher $events,
        ?CacheInterface $cache = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($name, $schemes, $cache, $logger);

        $this->store = new PagesStore($path, $config->getString('system.pages.content.extension'), $templates);
    }

    /**
     * Get a page by route, or return `null` if it does not exist
     *
     * Pages which are not listed are found too
     *
     * @param string|null $language Code of the language, or `null` for the page already created or the current language
     *
     * @throws InvalidContentException If the content file of the page, or of one of its ancestors, is not valid
     */
    public function find(string $id, ?string $language = null): ?Page
    {
        $relativePath = $this->store->routeToPath($id === '/' ? $this->config->getString('system.pages.index') : $id);

        return $relativePath !== null ? $this->at($relativePath, $language) : null;
    }

    /**
     * Get the page which responds to a route, or `null` if there is none
     *
     * If more pages have the same route, their own ones come first, then the canonical ones
     *
     * @since 3.0.0
     */
    public function resolve(string $route): ?Page
    {
        if (($page = $this->find($route)) !== null) {
            return $page;
        }

        $id = $this->definedRoutes()[Str::wrap($route, '/')] ?? null;

        return $id !== null ? $this->find($id) : null;
    }

    /**
     * Get the index page
     *
     * @throws PageNotFoundException   If the index page cannot be found
     * @throws InvalidContentException If the content file of the page is not valid
     */
    public function index(): Page
    {
        return $this->find('/') ?? throw new PageNotFoundException('Index page not found');
    }

    /**
     * Get the error page
     *
     * @throws PageNotFoundException   If the error page cannot be found
     * @throws InvalidContentException If the content file of the page is not valid
     */
    public function error(): Page
    {
        return $this->find($this->config->getString('system.pages.error')) ?? throw new PageNotFoundException('Error page not found');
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
        return $this->store->absolutePath(DIRECTORY_SEPARATOR);
    }

    /**
     * Get the last modified time of the content directory
     */
    public function lastModifiedTime(): int
    {
        return FileSystem::lastModifiedTime($this->path());
    }

    /**
     * Check if any of the pages has been modified since the given time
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
        return $this->collect($this->store->list(DIRECTORY_SEPARATOR));
    }

    public function get(Criteria $criteria, array $sort = [], ?int $limit = null, int $offset = 0): PageCollection
    {
        // Finding many pages by route would be slow
        return $this->collect(array_column($this->select($criteria, $sort, $limit, $offset, ['relativePath']), 'relativePath'));
    }

    /**
     * Get all the terms of a taxonomy used by the pages
     *
     * @return list<string>
     */
    public function taxonomyTerms(string $taxonomy): array
    {
        $terms = [];

        foreach ($this->query()->select('template', 'taxonomy') as $item) {
            // The field converts also the terms written as text
            foreach ((array) $this->comparable($item, "taxonomy.{$taxonomy}", $item['taxonomy'][$taxonomy] ?? []) as $term) {
                if (is_string($term)) {
                    $terms[$term] = $term;
                }
            }
        }

        return array_values($terms);
    }

    /**
     * Create a query on the pages
     */
    public function query(): PageQuery
    {
        return new PageQuery($this, $this->pageCollectionFactory, $this->paginationFactory);
    }

    /**
     * Create a new page, which is not written until it is saved
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data = []): Page
    {
        return new Page($data, pages: $this);
    }

    /**
     * Save a page, moving its files if needed, and get it as it has been saved
     *
     * The given page is not updated, so use the returned one from now on
     *
     * @param string|null $language Code of the language to save the page in, or `null` for the one of the page
     *
     * @throws InvalidValueException If the language is invalid or a page with the same route already exists
     * @throws ValidationException   If a modified value, or any value if the page is new, is not valid
     */
    public function save(Page $page, ?string $language = null): Page
    {
        $this->events->dispatch(new PageBeforeSaveEvent($page));

        $savedPage = $this->write($page, $language);

        $this->events->dispatch(new PageAfterSaveEvent($savedPage));

        return $savedPage;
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

        $this->events->dispatch(new PageBeforeDuplicateEvent($page, $with));

        // The copied values are not validated, as the page may already have invalid ones
        $duplicatePage = $this->create([...$page->data(), 'language' => $page->language()]);

        $duplicatePage->setMultiple([
            'routes' => [],
            'num'    => null,
            'slug'   => $this->copySlug($page),
            ...$with,
        ]);

        $duplicatePage = $this->write($duplicatePage, $language, $page);

        $this->events->dispatch(new PageAfterDuplicateEvent($page, $duplicatePage));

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

        $this->events->dispatch(new PageBeforeDeleteEvent($page));

        if ($page->relativePath() !== null) {
            $onlyLanguage = !$allLanguages && $page->contentFile() !== null && $page->languages()->available()->count() > 1;

            $this->store->delete($page->relativePath(), $onlyLanguage ? $page->contentFile()->name() : null);
        }

        $this->events->dispatch(new PageAfterDeleteEvent($page));
    }

    /**
     * Get the children of an existing page, or the pages of the first level, sorted as defined by the respective scheme
     *
     * Without the `children.sort` option pages are in the order of their directories
     *
     * @throws UnexpectedValueException If the direction of sorting is invalid
     */
    public function childrenOf(?Page $page): PageCollection
    {
        $relativePaths = $this->store->list($page?->relativePath() ?? DIRECTORY_SEPARATOR, recursive: false);
        $sort = ($page ?? $this)->scheme()->options()->get('children.sort', []);

        // Only these pages are read, while a query would read all of them
        return $this->collect($sort === [] ? $relativePaths : array_column($this->sort(iterator_to_array($this->read($relativePaths)), $sort), 'relativePath'));
    }

    /**
     * Get the collection of the pages with the given paths
     */
    protected function collect(array $references): PageCollection
    {
        $pages = [];

        foreach ($this->findEach($references, $this->at(...)) as $page) {
            // The file may have been deleted in the meantime
            if ($page->hasContentFile()) {
                $pages[$page->route() ?? ''] = $page;
            }
        }

        return $this->pageCollectionFactory->make($pages);
    }

    /**
     * Get a field of the scheme of a page, unless the values are not read from the frontmatter
     */
    protected function field(array $item, string $name): ?Field
    {
        if (in_array($name, [...self::PAGE_KEYS, ...self::COMPUTED_KEYS], true)) {
            return null;
        }

        return parent::field($item, $name);
    }

    /**
     * Get the value used to sort a page by a field, which is the last modified time if the publish date is missing
     */
    protected function sortValue(array $item, string $field): mixed
    {
        return $field === 'publishDate'
            ? $this->pageStatuses->schedule($this->value($item, 'publishDate'), null)->publishTime() ?? $item['lastModifiedTime']
            : parent::sortValue($item, $field);
    }

    protected function revision(): ?string
    {
        return $this->store->revision();
    }

    /**
     * Get the data the results of a query depend on, which are the same in all the languages if only paths are used
     */
    protected function context(array $fields): array
    {
        $context = ['path' => $this->path()];

        if (array_diff($fields, self::PATH_KEYS) === []) {
            return $context;
        }

        return [
            ...$context,
            'language' => $this->language(),
            'dates'    => [$this->config->get('system.date'), date_default_timezone_get()],
            'statuses' => Arr::map($this->pageStatuses->names(), fn(string $name): array => [$name, $this->pageStatuses->get($name)?->isPublished()]),
            'schemes'  => $this->schemesRevision(Arr::map($this->templates->toArray(), static fn(Template $template): Scheme => $template->scheme())),
        ];
    }

    protected function defaults(): array
    {
        return Page::defaults();
    }

    /**
     * Read the data of the pages, sorted by path
     *
     * @param list<string>|null $relativePaths Paths of the pages, or `null` to read all of them
     */
    protected function read(?array $relativePaths = null): iterable
    {
        $now = time();
        $language = $this->language();
        $invalidPaths = [];
        $unknownStatuses = [];

        foreach ($relativePaths ?? $this->store->list() as $relativePath) {
            // Pages cannot be created without their ancestors
            if (array_any($invalidPaths, static fn(string $invalidPath): bool => str_starts_with($relativePath, $invalidPath))) {
                continue;
            }

            try {
                $content = $this->readContent($relativePath, $language);
            } catch (InvalidContentException $e) {
                $this->addError($e);
                $invalidPaths[] = $relativePath;
                continue;
            }

            ['contentFile' => $contentFile, 'template' => $template] = $content;

            // The file may have been deleted in the meantime
            if ($contentFile === null) {
                continue;
            }

            $scheme = $this->itemScheme($content);

            $item = [
                ...$content['frontmatter'],
                ...array_intersect_key($content, array_flip(self::PATH_KEYS)),
                'template'         => $template,
                'language'         => $content['language'],
                'lastModifiedTime' => $contentFile->lastModifiedTime(),
                'content'          => $contentFile->content(),
                'allowsChildren'   => $scheme?->options()->get('children') !== false,
            ];

            $pageSchedule = $this->pageStatuses->schedule($this->value($item, 'publishDate'), $this->value($item, 'unpublishDate'));
            $item['published'] = $this->pageStatuses->isPublished($item['status'], $pageSchedule);

            // Log an unknown status only with the first page which has it
            if (!in_array($item['status'], [...$this->pageStatuses->names(), ...$unknownStatuses], true)) {
                $unknownStatuses[] = $item['status'];
                $this->logWarning('Pages with the unknown status "{status}" are not published, e.g. "{path}"', [
                    'status' => is_scalar($item['status']) ? $item['status'] : get_debug_type($item['status']),
                    'path'   => $relativePath,
                ]);
            }

            if ($item['status'] === Page::PAGE_STATUS_SCHEDULED) {
                $change = $pageSchedule->nextChange($now);
                $this->expiration = min($change ?? $this->expiration, $this->expiration ?? $change);
            }

            yield $item['route'] => $item;
        }
    }

    /**
     * Get the scheme of the template of a page
     */
    protected function itemScheme(array $item): ?Scheme
    {
        return $this->templates->get($item['template'])?->scheme();
    }

    /**
     * Read what is needed to create a page or to use its data in queries
     *
     * @param string|null $language Preferred language. If not available, the first one is used
     *
     * @throws InvalidContentException If the content file is not valid
     *
     * @return PageContent
     */
    private function readContent(string $relativePath, ?string $language): array
    {
        $content = $this->store->find($relativePath, $language);

        return [
            'path' => FileSystem::normalizePath($this->store->absolutePath($relativePath)),
            ...$this->store->describe($relativePath),
            ...$content,
            'frontmatter' => $content['contentFile'] !== null
                ? $this->readFrontmatter($content['contentFile'], $this->itemScheme($content))
                : [],
        ];
    }

    /**
     * Get the frontmatter of a content file, with the keys used before Formwork 3.0 replaced by the current ones
     *
     * If the status is missing, it is obtained from `published` and the dates
     *
     * @return array<string, mixed>
     */
    private function readFrontmatter(ContentFile $contentFile, ?Scheme $scheme): array
    {
        $frontmatter = $contentFile->frontmatter();

        if (array_key_exists('canonicalRoute', $frontmatter) && !array_key_exists('routes', $frontmatter)) {
            $frontmatter = $this->replaceKey($frontmatter, 'canonicalRoute', 'routes', ['canonical' => $frontmatter['canonicalRoute']]);
        }

        if (array_key_exists('status', $frontmatter)) {
            return [...$frontmatter, 'status' => $this->normalizeStatus($frontmatter['status'])];
        }

        $published = array_key_exists('published', $frontmatter)
            ? $frontmatter['published'] ?? false
            : $scheme?->defaultValue('published');

        $status = match (true) {
            $published === null              => $scheme?->defaultValue('status') ?? Page::PAGE_STATUS_PUBLISHED,
            Constraint::isTruthy($published) => Page::PAGE_STATUS_PUBLISHED,
            default                          => Page::PAGE_STATUS_DRAFT,
        };

        if ($status === Page::PAGE_STATUS_PUBLISHED) {
            $now = time();
            $pageSchedule = $this->pageStatuses->schedule($frontmatter['publishDate'] ?? null, $frontmatter['unpublishDate'] ?? null);

            if (!$pageSchedule->isPublished($now) || $pageSchedule->nextChange($now) !== null) {
                $status = Page::PAGE_STATUS_SCHEDULED;
            }
        }

        return array_key_exists('published', $frontmatter)
            ? $this->replaceKey($frontmatter, 'published', 'status', $status)
            : $frontmatter + ['status' => $status];
    }

    /**
     * Get the name of the status written in a content file, regardless of its case
     *
     * Pages with an empty status are drafts, like the ones with an empty `published` before Formwork 3.0
     */
    private function normalizeStatus(mixed $status): mixed
    {
        if ($status === null || $status === '') {
            return Page::PAGE_STATUS_DRAFT;
        }

        $names = $this->pageStatuses->names();

        if (!is_string($status) || in_array($status, $names, true)) {
            return $status;
        }

        return array_find($names, static fn(string $name): bool => strcasecmp($name, trim($status)) === 0) ?? $status;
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
     * Write the content of a page, only if something has changed, and get the page as it has been written
     *
     * @param Page|null $source Page the given one is a copy of
     */
    private function write(Page $page, ?string $language, ?Page $source = null): Page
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
        $frontmatter = $page->validate(onlyModified: $from !== null || $source !== null);
        $content = str_replace("\r\n", "\n", $page->data()['content']);

        $relativePath = $this->pathToSave($page);

        if (!$this->hasChanges($page, $relativePath, $language, $frontmatter, $content)) {
            return $page;
        }

        $this->checkChangedRoutes($page, $language, $frontmatter);

        // The page may have been deleted after being loaded
        if ($from !== null && $this->store->exists($from)) {
            $this->store->update($from, $page->template()->name(), $language, $frontmatter, $content, $relativePath);
        } else {
            $this->store->insert($relativePath, $page->template()->name(), $language, $frontmatter, $content);
        }

        if ($source?->relativePath() !== null) {
            $this->store->copyFiles($source->relativePath(), $relativePath);
        }

        return $this->created[$relativePath] = $this->load($relativePath, $language);
    }

    /**
     * Get the path to save a page to, from its parent, number and slug
     *
     * @throws InvalidValueException If there is another page with the same route
     */
    private function pathToSave(Page $page): string
    {
        $parent = $page->parent();

        // The route is checked here since both the parent and the slug may have changed
        $existingPage = $this->find(($parent?->route() ?? '/') . $page->slug() . '/');

        if ($existingPage !== null && $existingPage->relativePath() !== $page->relativePath()) {
            throw new InvalidValueException('A page with the same route already exists', 'alreadyExists');
        }

        $num = $this->num($page);
        $directory = ($num !== null ? "{$num}-" : '') . $page->slug();

        return FileSystem::joinPaths($parent?->relativePath() ?? DIRECTORY_SEPARATOR, $directory, DIRECTORY_SEPARATOR);
    }

    /**
     * Check if what is about to be saved is different from the content file of a page
     *
     * @param array<string, mixed> $frontmatter
     */
    private function hasChanges(Page $page, string $relativePath, ?string $language, array $frontmatter, string $content): bool
    {
        if ($relativePath !== $page->relativePath()) {
            return true;
        }

        // The file is compared, instead of what the page has been loaded with, as it may have been saved in the meantime
        $current = $this->store->find($relativePath, $language);
        $contentFile = $current['contentFile'];

        return $contentFile === null
            || $page->template()->name() !== $current['template']
            || $language !== $current['language']
            || $frontmatter !== $this->readFrontmatter($contentFile, $page->scheme())
            || $content !== $contentFile->content();
    }

    /**
     * Ensure that no other page responds to the routes defined by a page, only if they have changed
     *
     * @param array<string, mixed> $frontmatter
     *
     * @throws InvalidValueException If a route is already used
     */
    private function checkChangedRoutes(Page $page, ?string $language, array $frontmatter): void
    {
        // The routes defined by the other pages are read in the current language
        if (!in_array($language, [null, $this->language()], true)) {
            return;
        }

        $contentFile = $page->contentFile();
        $routes = $frontmatter['routes'] ?? [];
        $previousRoutes = $contentFile !== null ? $this->readFrontmatter($contentFile, $page->scheme())['routes'] ?? [] : [];

        if ($routes === $previousRoutes) {
            return;
        }

        $routes = (array) $routes;

        foreach ([$routes['canonical'] ?? null, ...(array) ($routes['aliases'] ?? [])] as $route) {
            $otherPage = is_string($route) && $route !== '' ? $this->resolve($route) : null;

            if ($otherPage !== null && $otherPage->relativePath() !== $page->relativePath()) {
                throw new InvalidValueException(sprintf('The route "%s" is already used by the page "%s"', $route, $otherPage->route()), 'routeAlreadyUsed');
            }
        }
    }

    /**
     * Get the IDs of the pages by the routes they define with `routes.canonical` and `routes.aliases`
     *
     * @return array<string, string>
     */
    private function definedRoutes(): array
    {
        $isDefined = static fn(string $field): Closure => static fn(Criteria $criteria): Criteria => $criteria
            ->where($field, '!=', null)
            ->where($field, '!=', '')
            ->where($field, '!=', []);

        // All of them are requested at once, so that wrong routes do not fill the cache
        $pages = $this->where($isDefined('routes.canonical'))->orWhere($isDefined('routes.aliases'))->select('route', 'routes.canonical', 'routes.aliases')->toArray();

        $definedRoutes = [];

        // Canonical routes come first
        foreach (['routes.canonical', 'routes.aliases'] as $key) {
            foreach ($pages as $page) {
                foreach ((array) $page[$key] as $route) {
                    if (is_string($route) && $route !== '') {
                        $definedRoutes[Path::normalize(Str::wrap($route, '/'))] ??= $page['route'];
                    }
                }
            }
        }

        return $definedRoutes;
    }

    /**
     * Get the number to save a page with
     *
     * New pages are put after their siblings, including the skipped ones, unless these are sorted by a scheme
     */
    private function num(Page $page): ?int
    {
        $parent = $page->parent();
        $isSorted = ($parent ?? $this)->scheme()->options()->get('children.sort', []) !== [];

        // Without a number, the one at the beginning of the slug would be read as such
        $isNeeded = ($page->relativePath() === null && !$isSorted) || preg_match(Page::NUM_REGEX, (string) $page->slug());

        if ($page->num() !== null || !$isNeeded) {
            return $page->num();
        }

        $relativePaths = $this->store->list($parent?->relativePath() ?? DIRECTORY_SEPARATOR, recursive: false);

        return 1 + (int) max([0, ...Arr::map($relativePaths, fn(string $relativePath): ?int => $this->store->describe($relativePath)['num'])]);
    }

    /**
     * Get the pages with the same parent as the given one, which may be included
     */
    private function siblingsOf(Page $page): PageCollection
    {
        // The children of the parent may not include the pages added recently, so they are listed again
        return $this->collect($this->store->list($page->parent()?->relativePath() ?? DIRECTORY_SEPARATOR, recursive: false));
    }

    /**
     * Get the first available slug for the copy of a page
     */
    private function copySlug(Page $page): string
    {
        $slug = "{$page->slug()}-copy";
        $counter = 1;

        $slugs = $this->siblingsOf($page)->everyItem()->slug();
        $parentRoute = $page->parent()?->route() ?? '/';

        // Skipped pages are not among the siblings, but their directories exist
        while ($slugs->contains($slug) || $this->store->routeToPath("{$parentRoute}{$slug}/") !== null) {
            $counter++;
            $slug = "{$page->slug()}-copy-{$counter}";
        }

        return $slug;
    }

    /**
     * Get the page with the given path, always returning the same instance
     *
     * @param string|null $language Code of the language, or `null` for the page already created or the current language
     */
    private function at(string $relativePath, ?string $language = null): Page
    {
        $page = $this->created[$relativePath] ?? null;

        // The page may have been moved after being created
        if ($page?->relativePath() !== $relativePath || ($language !== null && (string) $page->language() !== $language)) {
            $page = $this->load($relativePath, $language);
        }

        return $this->created[$relativePath] = $page;
    }

    /**
     * Load the page with the given path
     */
    private function load(string $relativePath, ?string $language): Page
    {
        return new Page(['language' => $language], pages: $this, content: $this->readContent($relativePath, $language ?? $this->language()));
    }

    /**
     * Get the code of the current language
     */
    private function language(): ?string
    {
        return $this->languages->current()?->code();
    }
}
