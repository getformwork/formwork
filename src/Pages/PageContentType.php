<?php

namespace Formwork\Pages;

use Formwork\Config\Config;
use Formwork\Content\ContentType;
use Formwork\Content\Query;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Languages\Languages;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Templates\Templates;
use Formwork\Utils\Arr;
use Formwork\Utils\Date;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;
use UnexpectedValueException;

/**
 * Pages in a content directory
 *
 * The id of a page is its route, e.g. `/blog/hello-world/`, so it changes when the page is moved.
 *
 * Queries work on the frontmatter of the content files in the current language, with the default values of the pages in
 * place of the missing ones, along with `content` and the keys in `PageContentType::PAGE_KEYS`.
 *
 * @since 3.0.0
 *
 * @extends ContentType<Page, PageCollection>
 */
final class PageContentType extends ContentType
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
    private const array STATUS_KEYS = ['published', 'publishDate', 'unpublishDate'];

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
        $scheme = $page?->scheme() ?? $this->scheme();

        $pageCollection = $this->under($page?->relativePath() ?? DIRECTORY_SEPARATOR);

        // Sorting is stable, so the first criterion must be the last to be applied
        foreach (array_reverse($scheme->options()->get('children.sort', [])) as $key => $direction) {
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
    public function expiration(array $fields): ?int
    {
        return in_array('isPublished', $fields, true) || in_array('*', $fields, true) ? $this->nextStatusChange : null;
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

            $defaults[$template] ??= $this->defaultValues($this->templateScheme($template));

            $item = [
                ...Arr::override($defaults[$template], $contentFile->frontmatter()),
                ...$this->store->describe($path),
                'template'         => $template,
                'language'         => $pageLanguage,
                'lastModifiedTime' => $contentFile->lastModifiedTime(),
                'content'          => $contentFile->content(),
            ];

            foreach (['publishDate', 'unpublishDate'] as $key) {
                $this->nextStatusChange = $this->earliestChange($item[$key] ?? null, $now);
            }

            yield $item['route'] => $item;
        }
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
        return $scheme === null ? [] : Arr::filter(Page::defaultValuesFor($scheme), static fn(mixed $value): bool => array_all(
            is_array($value) ? Arr::flatten($value) : [$value],
            static fn(mixed $item): bool => $item === null || is_scalar($item),
        ));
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
     * Get the first time the status of a page may change, between the one already found and the given date
     */
    private function earliestChange(mixed $date, int $now): ?int
    {
        try {
            $time = match (true) {
                // YAML parses unquoted dates as timestamps
                is_int($date)                    => $date,
                is_string($date) && $date !== '' => Date::toTimestamp($date, $this->dateFormats()),
                default                          => null,
            };
        } catch (InvalidArgumentException) {
            $time = null;
        }

        // The status may change both when the date is reached and right after it
        $times = array_filter([$time, $time !== null ? $time + 1 : null, $this->nextStatusChange], static fn(?int $time): bool => $time !== null && $time > $now);

        return $times !== [] ? min($times) : null;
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
