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
use Formwork\Http\ResponseStatus;
use Formwork\Languages\Language;
use Formwork\Languages\Languages;
use Formwork\Pages\Events\PageAfterDeleteEvent;
use Formwork\Pages\Events\PageAfterDuplicateEvent;
use Formwork\Pages\Events\PageAfterSaveEvent;
use Formwork\Pages\Events\PageBeforeDeleteEvent;
use Formwork\Pages\Events\PageBeforeDuplicateEvent;
use Formwork\Pages\Events\PageBeforeSaveEvent;
use Formwork\Pages\Events\PageLoadedEvent;
use Formwork\Pages\Events\PageRenderEvent;
use Formwork\Pages\Traits\PageStatus;
use Formwork\Pages\Traits\PageTraversal;
use Formwork\Pages\Traits\PageUid;
use Formwork\Pages\Traits\PageUri;
use Formwork\Parsers\Yaml;
use Formwork\Site;
use Formwork\Templates\Template;
use Formwork\Utils\Arr;
use Formwork\Utils\Date;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Stringable;
use UnexpectedValueException;

class Page extends Model implements Stringable
{
    use PageStatus;
    use PageTraversal;
    use PageUid;
    use PageUri;

    /**
     * Page `published` status
     */
    public const string PAGE_STATUS_PUBLISHED = 'published';

    /**
     * Page `not published` status
     */
    public const string PAGE_STATUS_NOT_PUBLISHED = 'notPublished';

    /**
     * Page num regex
     */
    public const string NUM_REGEX = '/^(\d+)-/';

    protected const string MODEL_IDENTIFIER = 'page';

    protected const array DEFAULTS = [
        'published'      => true,
        'publishDate'    => null,
        'unpublishDate'  => null,
        'routable'       => true,
        'listed'         => true,
        'cacheable'      => true,
        'canonicalRoute' => null,
        'headers'        => [],
        'responseStatus' => 200,
        'metadata'       => [],
        'taxonomy'       => [],
        'content'        => '',
    ];

    /**
     * Ignored field names on frontmatter generation
     *
     * @var list<string>
     */
    protected const array IGNORED_FIELD_NAMES = ['content', 'slug', 'template', 'parent'];

    /**
     * Ignored field types on frontmatter generation
     *
     * @var list<string>
     */
    protected const array IGNORED_FIELD_TYPES = ['upload'];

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
     * Page content file
     */
    protected ?ContentFile $contentFile = null;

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
     * Page loading state
     */
    protected bool $loaded = false;

    /**
     * Reference to the site
     */
    protected Site $site;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        array $data,
        ?App $app = null,
    ) {
        if ($app !== null) {
            $this->app = $app;
        }

        $this->fill($data);

        $this->load();
    }

    public function __toString(): string
    {
        return (string) ($this->title() ?? $this->slug());
    }

    /**
     * Return site
     */
    #[Getter]
    public function site(): Site
    {
        return $this->site ??= $this->app()->site();
    }

    /**
     * Set site
     */
    #[Setter]
    public function setSite(Site $site): void
    {
        if (isset($this->site)) {
            throw new RuntimeException('Site already set for the page');
        }
        $this->site = $site;
    }

    /**
     * Save page contents and move files if needed
     *
     * @param string|null $language Language code to save the page in
     *
     * @throws UnexpectedValueException If parent or parent content path is missing
     * @throws InvalidValueException    If the language is invalid or a page with the same route already exists
     * @throws ValidationException      If a modified value, or any value if the page is new, is not valid
     */
    public function save(?string $language = null): void
    {
        $this->app()->events()->dispatch(new PageBeforeSaveEvent($this));

        $this->write($language, copy: false);

        $this->app()->events()->dispatch(new PageAfterSaveEvent($this));
    }

    /**
     * Duplicate the page
     *
     * @param array<string, mixed> $with     Data to override in the duplicated page
     * @param string|null          $language Language code to duplicate the page in
     *
     * @throws UnexpectedValueException If parent or parent content path is missing
     * @throws InvalidValueException    If the language is invalid or a page with the same route already exists
     *
     * @since 2.2.0
     */
    public function duplicate(array $with = [], ?string $language = null): Page
    {
        if (!$this->isDuplicable()) {
            throw new RuntimeException('Cannot duplicate a non-duplicable page');
        }

        $this->app()->events()->dispatch(new PageBeforeDuplicateEvent($this, $with));

        $duplicatePage = clone $this;

        // Generate a unique slug by checking for existing copies
        $baseSlug = $this->slug();
        $newSlug = "{$baseSlug}-copy";
        $counter = 1;

        if ($this->parent() !== null) {
            // Retrieve a fresh collection of sibling pages to ensure the new slug is unique
            // `$this->parent()->children()` is cached and may not include recently added pages
            $slugs = $this->site()
                ->retrievePages((string) $this->parent()->contentPath())
                ->everyItem()
                ->slug();

            while ($slugs->contains($newSlug)) {
                $counter++;
                $newSlug = "{$baseSlug}-copy-{$counter}";
            }
        }

        $duplicatePage->setMultiple([
            'path'           => null,
            'canonicalRoute' => null,
            'slug'           => $newSlug,
            ...$with,
        ]);

        $duplicatePage->write($language, copy: true);

        $this->app()->events()->dispatch(new PageAfterDuplicateEvent($this, $duplicatePage));

        return $duplicatePage;
    }

    /**
     * Delete the page
     *
     * @since 2.2.1
     *
     * @param bool $allLanguages Whether to delete all language versions of the page
     *
     * @throws RuntimeException If the page is not deletable
     */
    public function delete(bool $allLanguages = false): void
    {
        if (!$this->isDeletable()) {
            throw new RuntimeException('Cannot delete a non-deletable page');
        }

        $this->app()->events()->dispatch(new PageBeforeDeleteEvent($this));

        if ($this->contentPath() !== null) {
            // Delete just the content file only if there are more than one language
            if ($this->contentFile() !== null && !$allLanguages && count($this->languages()->available()) > 1) {
                FileSystem::delete($this->contentFile()->path());
            } else {
                FileSystem::delete($this->contentPath(), recursive: true);
            }
        }

        $this->app()->events()->dispatch(new PageAfterDeleteEvent($this));
    }

    /**
     * Render page to string
     */
    public function render(): string
    {
        $vars = [];

        $this->app()->events()->dispatch(new PageRenderEvent($this, $vars));

        return $this->template()->render(['page' => $this, ...$vars]);
    }

    /**
     * Get page path
     */
    #[Getter]
    public function path(): ?string
    {
        return $this->path;
    }

    /**
     * Get page relative path
     */
    #[Getter]
    public function relativePath(): ?string
    {
        return $this->relativePath;
    }

    /**
     * Return page content path
     */
    public function contentPath(): ?string
    {
        return $this->path;
    }

    /**
     * Return page content relative path
     */
    public function contentRelativePath(): ?string
    {
        return $this->relativePath;
    }

    /**
     * Get page route
     */
    #[Getter]
    public function route(): ?string
    {
        return $this->route;
    }

    /**
     * Get the canonical page URI, or `null` if not available
     */
    #[Getter]
    public function canonicalRoute(): ?string
    {
        $canonicalRoute = $this->rawValue('canonicalRoute');

        return empty($canonicalRoute) ? null : Path::normalize($canonicalRoute);
    }

    /**
     * Get page slug
     */
    #[Getter]
    public function slug(): ?string
    {
        return $this->slug;
    }

    /**
     * Get page num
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
     * Return page icon
     */
    #[Getter]
    public function icon(): string
    {
        return $this->rawValue('icon') ?? $this->scheme()->options()->get('icon', 'page');
    }

    /**
     * Get page filename
     */
    #[Getter]
    public function contentFile(): ?ContentFile
    {
        return $this->contentFile;
    }

    /**
     * Get page template
     */
    #[Getter]
    public function template(): Template
    {
        return $this->template;
    }

    /**
     * Get page last modified time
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
     * Get page language
     */
    #[Getter]
    public function language(): ?Language
    {
        return $this->language;
    }

    /**
     * Get page languages
     */
    #[Getter]
    public function languages(): Languages
    {
        return $this->languages;
    }

    /**
     * Get page metadata
     */
    #[Getter]
    public function metadata(): MetadataCollection
    {
        if (isset($this->metadata)) {
            return $this->metadata;
        }

        $metadata = $this->site()->metadata()->clone();
        $metadata->setMultiple(Arr::override($this->defaultValues()['metadata'], $this->data['metadata'] ?? []));
        return $this->metadata = $metadata;
    }

    /**
     * Get page taxonomy
     *
     * @return array<string, list<string>>
     *
     * @since 2.2.0
     */
    #[Getter]
    public function taxonomy(): array
    {
        return Arr::override($this->defaultValues()['taxonomy'], $this->data['taxonomy'] ?? []);
    }

    /**
     * Get page HTTP response status
     */
    #[Getter]
    public function responseStatus(): ResponseStatus
    {
        if (isset($this->responseStatus)) {
            return $this->responseStatus;
        }

        // Normalize response status
        $this->responseStatus = ResponseStatus::fromCode((int) $this->rawValue('responseStatus'));

        // Get a default 404 Not Found status for the error page
        if (
            $this->isErrorPage() && $this->responseStatus() === ResponseStatus::OK
            && $this->contentFile === null
        ) {
            $this->responseStatus = ResponseStatus::NotFound;
        }

        return $this->responseStatus;
    }

    /**
     * Get page files
     */
    #[Getter]
    public function files(): FileCollection
    {
        if (isset($this->files)) {
            return $this->files;
        }

        $files = [];

        if ($this->path !== null && FileSystem::isDirectory($this->path, assertExists: false)) {
            $fileFactory = $this->app()->getService(FileFactory::class);
            $contentExtension = $this->app()->config()->getString('system.pages.content.extension');
            $metadataExtension = $this->app()->config()->getString('system.files.metadataExtension');
            $allowedExtensions = $this->app()->config()->getArray('system.files.allowedExtensions', []);

            foreach (FileSystem::listFiles($this->path) as $file) {
                $extension = '.' . FileSystem::extension($file);

                if (
                    $extension !== $contentExtension
                    && !str_ends_with($file, $metadataExtension)
                    && in_array($extension, $allowedExtensions, true)
                ) {
                    $files[] = $fileFactory->make(FileSystem::joinPaths($this->path, $file));
                }
            }
        }

        return $this->files = new FileCollection($files)->sort();
    }

    /**
     * Return all page images
     */
    #[Getter(export: false)]
    public function images(): FileCollection
    {
        return $this->files()->filterBy('type', 'image');
    }

    /**
     * Return all page videos
     */
    #[Getter(export: false)]
    public function videos(): FileCollection
    {
        return $this->files()->filterBy('type', 'video');
    }

    /**
     * Return all page audios
     *
     * @since 2.3.6
     */
    #[Getter(export: false)]
    public function audios(): FileCollection
    {
        return $this->files()->filterBy('type', 'audio');
    }

    /**
     * Return all page media files (images, videos, and audios)
     */
    #[Getter(export: false)]
    public function media(): FileCollection
    {
        return $this->files()->filterBy('type', fn(string $type) => in_array($type, ['image', 'video', 'audio'], true));
    }

    /**
     * Return whether the page has loaded
     */
    #[Getter(key: 'loaded')]
    public function hasLoaded(): bool
    {
        return $this->loaded;
    }

    /**
     * Return whether the page has a content file
     */
    public function hasContentFile(): bool
    {
        return $this->contentFile !== null;
    }

    /**
     * Return whether the page content data is empty
     */
    public function isEmpty(): bool
    {
        return  $this->contentFile === null || $this->contentFile->isEmpty();
    }

    /**
     * Return whether the page is published
     */
    public function isPublished(): bool
    {
        return $this->status() === self::PAGE_STATUS_PUBLISHED;
    }

    /**
     * Return whether the page is site
     */
    public function isSite(): bool
    {
        return false;
    }

    /**
     * Return whether the page is the index page
     */
    public function isIndexPage(): bool
    {
        return $this === $this->site()->indexPage();
    }

    /**
     * Return whether the page is the error page
     */
    public function isErrorPage(): bool
    {
        return $this === $this->site()->errorPage();
    }

    /**
     * Return whether the page is locked
     *
     * The index and error pages are found by their route, so they cannot be renamed, moved or deleted
     *
     * @since 3.0.0
     */
    public function isLocked(): bool
    {
        return $this->isIndexPage() || $this->isErrorPage();
    }

    /**
     * Return whether this is the currently active page
     */
    public function isCurrent(): bool
    {
        return $this->site()->currentPage() === $this;
    }

    /**
     * Return whether the page scheme allows children
     *
     * @since 3.0.0
     */
    public function allowsChildren(): bool
    {
        return $this->scheme()->options()->get('children') !== false;
    }

    /**
     * Return whether the page can be reordered among its siblings
     *
     * Pages without a num don't have a position, others can be reordered if allowed by both their scheme and the parent one
     *
     * @since 3.0.0
     */
    public function isOrderable(): bool
    {
        return $this->num() !== null
            && $this->scheme()->options()->get('orderable', true)
            && $this->parent()?->hasOrderableChildren();
    }

    /**
     * Get the value of the given key used to sort the page among its siblings
     *
     * The publish date is read without loading the page fields, as they are not needed to sort many pages
     *
     * @internal
     */
    public function sortValue(string $key): mixed
    {
        if ($key !== 'publishDate') {
            return $this->get($key);
        }

        $publishDate = $this->rawValue('publishDate');

        // Integers are accepted as timestamps, since YAML parses unquoted dates as such
        if (is_int($publishDate)) {
            return $publishDate;
        }

        if (is_string($publishDate) && $publishDate !== '') {
            try {
                return Date::toTimestamp($publishDate, [$this->app()->config()->getString('system.date.dateFormat'), $this->app()->config()->getString('system.date.datetimeFormat')]);
            } catch (InvalidArgumentException) {
                // Pages with unparsable dates are sorted as if the date were missing
            }
        }

        return $this->contentFile()?->lastModifiedTime() ?? time();
    }

    /**
     * Return whether the page is deletable
     */
    public function isDeletable(): bool
    {
        return !$this->hasChildren() && !$this->isLocked();
    }

    /**
     * Return whether the page is duplicable
     *
     * @since 2.2.0
     */
    public function isDuplicable(): bool
    {
        return !$this->hasChildren();
    }

    /**
     * Load page from disk and initialize fields
     *
     * Data loading order (later sources override earlier ones):
     * 1. Data passed to constructor
     * 2. Content file frontmatter
     * 3. Transient runtime keys (content, slug, template, parent)
     *
     * Default values are not part of the data, they are used by `get()` in place of the missing ones
     *
     * No validation occurs during load to allow loading pages with invalid data.
     * Validation happens when saving through `Page::write()`
     */
    protected function load(): void
    {
        /**
         * @var array<string, array{path: string, filename: string, template: string}>
         */
        $contentFiles = [];

        /**
         * @var list<string>
         */
        $languages = [];

        $config = $this->app()->config();

        $site = $this->site();

        if ($this->path !== null && FileSystem::isDirectory($this->path, assertExists: false)) {
            foreach (FileSystem::listFiles($this->path) as $file) {
                $name = FileSystem::name($file);

                $extension = '.' . FileSystem::extension($file);

                if ($extension === $config->getString('system.pages.content.extension')) {
                    $language = '';

                    if (preg_match('/^(.+)\.([a-z]+(?:-[a-z]+)?)$/', $name, $matches)) {
                        // Parse double extension
                        [, $name, $language] = $matches;
                    }

                    $hasTemplate = $site->templates()->has($name);

                    // Content files with a missing template are rendered with the default one,
                    // unless there is another content file with an existing template for the same language
                    if ($hasTemplate || !isset($contentFiles[$language])) {
                        $contentFiles[$language] = [
                            'path'     => FileSystem::joinPaths($this->path, $file),
                            'filename' => $file,
                            'template' => $hasTemplate ? $name : 'default',
                        ];
                        if ($language !== '' && !in_array($language, $languages, true)) {
                            $languages[] = $language;
                        }
                    }
                }
            }
        }

        if (!empty($contentFiles)) {
            // Get correct content file based on current language
            ksort($contentFiles);

            // Language may already be set
            $currentLanguage = $this->language ?? $site->languages()->current();

            /**
             * @var string
             */
            $key = isset($currentLanguage, $contentFiles[$currentLanguage->code()])
                ? $currentLanguage->code()
                : array_keys($contentFiles)[0];

            // Set actual language
            $this->language ??= $key !== '' ? new Language($key) : null;

            try {
                $this->contentFile ??= new ContentFile($contentFiles[$key]['path']);
            } catch (UnexpectedValueException) {
                $this->contentFile = null;
            }

            $this->template ??= $this->resolveTemplate($contentFiles[$key]['template']);

            $this->scheme ??= $site->schemes()->get("pages.{$this->template}");
        } else {
            $this->template ??= $this->resolveTemplate('default');

            $this->scheme ??= $site->schemes()->get("pages.{$this->template}");
        }

        $this->languages ??= $this->resolveLanguages($languages);

        $this->data = Arr::override(
            Arr::undot($this->data),
            Arr::undot($this->contentFile()?->frontmatter() ?? []),
            [
                'content'  => $this->contentFile?->content() ?? '',
                'slug'     => $this->slug ?? Str::slug($this->data['title'] ?? 'page'),
                'template' => $this->template,
                'parent'   => $this->parent() ?? $site,
            ],
        );

        $this->loaded = true;

        $this->app()->events()->dispatch(new PageLoadedEvent($this));
    }

    /**
     * Write page contents and move or copy files if needed
     *
     * @param string|null $language Language code to save the page in
     * @param bool        $copy     Whether to copy the page instead of moving it
     *
     * @throws UnexpectedValueException If parent or parent content path is missing
     * @throws InvalidValueException    If the language is invalid or a page with the same route already exists
     * @throws ValidationException      If a modified value, or any value if the page is new, is not valid
     *
     * @since 2.2.0
     */
    protected function write(?string $language = null, bool $copy = false): void
    {
        if ($this->parent() === null) {
            throw new UnexpectedValueException('Unexpected missing parent');
        }

        if ($this->parent()->contentPath() === null) {
            throw new UnexpectedValueException('Unexpected missing parent content path');
        }

        $config = $this->app()->config();

        $language ??= $this->language();

        if ($language !== null && !$this->site()->languages()->available()->has($language)) {
            throw new InvalidValueException('Invalid page language', 'invalidLanguage');
        }

        // Copies can have the same wrong values as the original page
        if ($this->contentPath() === null && !$copy) {
            $this->setInitialValues();
            $this->validate();
        } else {
            $this->validateModified();
        }

        $frontmatter = $this->getFrontmatterData();

        $content = str_replace("\r\n", "\n", $this->data['content']);

        $contentTemplate = $this->contentFile() !== null
            ? Str::before(basename($this->contentFile()->path()), '.')
            : $this->template()->name();

        $this->setNum();

        $contentDir = $this->num()
            ? "{$this->num()}-{$this->slug()}"
            : $this->slug();

        $contentPath = FileSystem::joinPaths(
            (string) $this->parent()?->contentPath(),
            $contentDir . '/',
        );

        // The route is checked here since both the parent and the slug may have changed
        $existingPage = $this->site()->findPage($this->parent()?->route() . $this->slug() . '/');

        if ($existingPage !== null && $existingPage->contentPath() !== $this->contentPath()) {
            throw new InvalidValueException('A page with the same route already exists', 'alreadyExists');
        }

        $differ = $contentPath !== $this->contentPath()
            || $contentTemplate !== $this->template->name()
            || $this->contentFile() === null
            // The published state may be missing from files not written by the page, which then have its default value
            || $frontmatter !== $this->contentFile()->frontmatter() + ['published' => $this->defaultValues()['published']]
            || $content !== $this->contentFile()->content()
            || (string) $language !== (string) $this->language();

        if ($differ) {
            $filename = $this->template->name();

            if ($language !== null) {
                $filename .= ".{$language}";
            }

            $filename .= $config->getString('system.pages.content.extension');

            $fileContent = Str::wrap(Yaml::encode($frontmatter), '---' . PHP_EOL) . $content;

            if ($contentPath !== $this->contentPath()) {
                if (!FileSystem::isDirectory($contentPath, assertExists: false)) {
                    FileSystem::createDirectory($contentPath, recursive: true);
                }
                if ($this->contentPath() !== null) {
                    if ($copy) {
                        FileSystem::copyDirectory($this->contentPath(), $contentPath, overwrite: FileSystem::isEmptyDirectory($contentPath, assertExists: false));
                    } else {
                        FileSystem::moveDirectory($this->contentPath(), $contentPath, overwrite: FileSystem::isEmptyDirectory($contentPath, assertExists: false));
                    }
                }
            } elseif ($contentTemplate !== $this->template->name() && $this->contentFile() !== null) {
                FileSystem::delete($this->contentFile()->path());
            }

            FileSystem::write($contentPath . $filename, $fileContent);

            $this->updateAfterWriting($contentPath, $filename, $language !== null ? (string) $language : null);

            if ($this->site()->contentPath() !== null) {
                FileSystem::touch($this->site()->contentPath());
            }
        }

        $this->modifiedKeys = [];
    }

    /**
     * Get frontmatter data for saving
     *
     * @return array<string, mixed>
     */
    protected function getFrontmatterData(): array
    {
        // Since `$this->data` already contains everything (including what was in the original frontmatter)
        // we just use the previous frontmatter to retain the key order and minimize the diff when saving
        $frontmatter = Arr::override(
            Arr::undot(array_fill_keys(array_keys($this->contentFile()?->frontmatter() ?? []), null)),
            ['published' => $this->get('published')],
            Arr::undot($this->data),
        );

        foreach (self::IGNORED_FIELD_NAMES as $name) {
            Arr::remove($frontmatter, $name);
        }

        foreach ($this->fields() as $field) {
            if (in_array($field->type(), self::IGNORED_FIELD_TYPES, true)) {
                Arr::remove($frontmatter, $field->name());
            }
        }

        $defaultValues = $this->defaultValues();

        // The value deciding whether the page is public is always written, so that it doesn't change with the scheme
        unset($defaultValues['published']);

        return Arr::exclude($frontmatter, $defaultValues);
    }

    /**
     * Set page path
     *
     * @throws UnexpectedValueException If site path is missing
     */
    #[Setter]
    protected function setPath(?string $path): void
    {
        if ($path === null) {
            $this->path = null;
            $this->relativePath = null;
            $this->route = null;
            $this->slug = null;
            return;
        }

        $this->path = FileSystem::normalizePath($path . '/');

        if ($this->site()->contentPath() === null) {
            throw new UnexpectedValueException('Unexpected missing site path');
        }

        $this->relativePath = Str::prepend(Path::makeRelative($this->path, $this->site()->contentPath(), DIRECTORY_SEPARATOR), DIRECTORY_SEPARATOR);

        $routePath = preg_replace('~[/\\\](\d+-)~', '/', $this->relativePath)
            ?? throw new RuntimeException(sprintf('Replacement failed with error: %s', preg_last_error_msg()));

        $this->route ??= Uri::normalize(Str::append($routePath, '/'));

        $this->slug ??= basename($this->route);
    }

    /**
     * Set the canonical page URI
     */
    #[Setter]
    protected function setCanonicalRoute(?string $canonicalRoute): void
    {
        if ($canonicalRoute !== null) {
            $canonicalRoute = Path::normalize($canonicalRoute);
        }
        $this->data['canonicalRoute'] = $canonicalRoute;
    }

    /**
     * Set page slug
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
     * Set page num
     *
     * If no arguments are passed, new pages are put after their siblings, unless these are sorted by the parent scheme
     */
    #[Setter]
    protected function setNum(?int $num = null): void
    {
        if (func_num_args() === 0) {
            $num = $this->num();

            if ($this->parent() === null) {
                $num = null;
            } elseif ($this->contentPath() === null) {
                $num = $this->parent()->hasSortedChildren()
                    ? null
                    : $num ?? 1 + (int) max([0, ...$this->parent()->children()->everyItem()->num()->values()]);
            }
        }

        $this->num = $num;
    }

    /**
     * Set page parent
     *
     * Pages with an empty parent belong to the first level of the site
     *
     * @throws InvalidValueException If the parent is invalid, is the page itself or one of its descendants
     */
    #[Setter]
    protected function setParent(Page|Site|string|null $parent): void
    {
        if ($parent === null || $parent === '') {
            $parent = $this->site();
        } elseif (is_string($parent)) {
            $parent = $this->site()->findPage($parent) ?? throw new InvalidValueException('Invalid parent', 'invalidParent');
        }
        if ($parent !== $this->parent() && $this->isLocked()) {
            throw new InvalidValueException('Cannot change parent of index or error pages', 'invalidParent');
        }
        if ($parent === $this || ($parent instanceof Page && $parent->isDescendantOf($this))) {
            throw new InvalidValueException('Cannot change parent to the page itself or one of its descendants', 'invalidParent');
        }
        $this->parent = $parent;
        $this->data['parent'] = $parent;
    }

    /**
     * Set page template
     *
     * @throws InvalidValueException If the template is invalid
     */
    #[Setter]
    protected function setTemplate(Template|string $template): void
    {
        $this->template = $this->resolveTemplate($template);
        $this->scheme = $this->site()->schemes()->get("pages.{$template}");
        $this->data['template'] = $this->template;

        // Fields depend on the scheme, so they are created again when needed
        unset($this->fields);
        $this->singleFields = [];
    }

    /**
     * Set page language
     *
     * The language determines the content file to load. To get the page in another language use `Site::retrievePage()`
     *
     * @throws LogicException If the page is already loaded
     */
    #[Setter]
    protected function setLanguage(Language|string|null $language): void
    {
        if ($this->hasLoaded()) {
            throw new LogicException('Cannot change the language of a page already loaded');
        }

        $this->language = is_string($language) ? new Language($language) : $language;
    }

    /**
     * Set page metadata
     *
     * @since 2.2.0
     *
     * @param array<string, mixed>|MetadataCollection $metadata
     */
    #[Setter]
    protected function setMetadata(MetadataCollection|array $metadata): void
    {
        if ($metadata instanceof MetadataCollection) {
            $this->metadata = $metadata;
            $this->data['metadata'] = $metadata->toArray();
        } else {
            unset($this->metadata);
            $this->data['metadata'] = $metadata;
        }
    }

    /**
     * Set page taxonomy
     *
     * @param array<mixed> $taxonomy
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
     * Set page HTTP response status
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
     * Validate page slug helper
     */
    protected function validateSlug(string $slug): bool
    {
        return (bool) preg_match(self::SLUG_REGEX, $slug);
    }

    /**
     * Resolve a template from a string or Template instance
     */
    protected function resolveTemplate(string|Template $template): Template
    {
        if (is_string($template)) {
            $template = $this->site()->templates()->get($template);
        }

        if ($template === null) {
            throw new InvalidValueException('Invalid page template', 'invalidTemplate');
        }

        return $template;
    }

    /**
     * Update the page so that it corresponds to the content file just written
     */
    private function updateAfterWriting(string $path, string $filename, ?string $language): void
    {
        $this->route = null;
        $this->setPath($path);

        $this->contentFile = new ContentFile(FileSystem::joinPaths($path, $filename));

        $languages = array_map(strval(...), $this->languages->available()->keys());

        if ($language !== null && !in_array($language, $languages, true)) {
            $languages[] = $language;
        }

        $this->language = $language !== null ? new Language($language) : null;
        $this->languages = $this->resolveLanguages($languages);

        $this->data = [
            ...Arr::undot($this->contentFile->frontmatter()),
            'content'  => $this->contentFile->content(),
            'slug'     => $this->slug,
            'template' => $this->template,
            'parent'   => $this->parent(),
        ];

        $this->singleFields = [];

        // These values are determined again when needed
        unset(
            $this->fields,
            $this->files,
            $this->metadata,
            $this->responseStatus,
            $this->lastModifiedTime,
            $this->status,
            $this->uid,
            $this->children,
            $this->descendants,
            $this->ancestors,
            $this->siblings,
            $this->inclusiveSiblings,
        );
    }

    /**
     * Get the page languages from the available ones
     *
     * @param list<string> $languages
     */
    private function resolveLanguages(array $languages): Languages
    {
        $defaultLanguage = in_array((string) $this->site()->languages()->default(), $languages, true)
            ? $this->site()->languages()->default()
            : null;

        return new Languages([
            'available' => $languages,
            'default'   => $defaultLanguage,
            'current'   => $this->language,
            'requested' => $this->site()->languages()->requested(),
            'preferred' => $this->site()->languages()->preferred(),
        ]);
    }
}
