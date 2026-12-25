<?php

namespace Formwork;

use Formwork\Config\Config;
use Formwork\Content\Model;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Files\FileCollection;
use Formwork\Files\FileFactory;
use Formwork\Languages\Languages;
use Formwork\Pages\ContentFile;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\MetadataCollection;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PageFactory;
use Formwork\Pages\Traits\PageTraversal;
use Formwork\Pages\Traits\PageUid;
use Formwork\Pages\Traits\PageUri;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Templates\Templates;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use Stringable;

class Site extends Model implements Stringable
{
    use PageTraversal;
    use PageUid;
    use PageUri;

    protected const string MODEL_IDENTIFIER = 'site';

    /**
     * Site path
     */
    protected ?string $path = null;

    /**
     * Site content path
     */
    protected ?string $contentPath = null;

    /**
     * Site content file
     */
    protected ?ContentFile $contentFile = null;

    /**
     * Site route
     */
    protected ?string $route = '/';

    /**
     * Site canonical route
     */
    protected ?string $canonicalRoute = null;

    /**
     * Site slug
     */
    protected ?string $slug = '';

    /**
     * Site languages
     */
    protected Languages $languages;

    /**
     * Site templates
     */
    protected Templates $templates;

    /**
     * Site users
     */
    protected Users $users;

    /**
     * Site last modified time
     */
    protected int $lastModifiedTime;

    /**
     * Site metadata
     */
    protected MetadataCollection $metadata;

    /**
     * Site storage (loaded pages)
     *
     * @var array<string, Page>
     */
    #[Getter]
    protected array $storage = [];

    /**
     * Site current page
     */
    protected ?Page $currentPage = null;

    /**
     * Site aliases
     *
     * @var array<string, string>
     */
    protected array $routeAliases = [];

    /**
     * Site files
     */
    protected FileCollection $files;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        array $data,
        protected Config $config,
        protected PageFactory $pageFactory,
        protected PageCollectionFactory $pageCollectionFactory,
    ) {
        $this->fill($data);
    }

    public function __toString(): string
    {
        return (string) $this->title();
    }

    public function site(): Site
    {
        return $this;
    }

    #[Getter]
    public function parent(): Page|Site|null
    {
        return $this->parent ??= null;
    }

    #[Getter]
    public function siblings(): PageCollection
    {
        return $this->siblings ??= $this->pageCollectionFactory->make([]);
    }

    #[Getter]
    public function inclusiveSiblings(): PageCollection
    {
        return $this->inclusiveSiblings ??= $this->pageCollectionFactory->make([$this->route() ?? '' => $this]);
    }

    /**
     * Get site path
     */
    #[Getter]
    public function path(): ?string
    {
        return $this->path;
    }

    /**
     * Get site filename
     */
    #[Getter]
    public function contentFile(): ?ContentFile
    {
        return $this->contentFile;
    }

    #[Getter]
    public function contentPath(): ?string
    {
        return $this->contentPath;
    }

    public function contentRelativePath(): ?string
    {
        return '/';
    }

    /**
     * Get site route
     */
    #[Getter]
    public function route(): ?string
    {
        return $this->route;
    }

    /**
     * Get site canonical route
     */
    #[Getter]
    public function canonicalRoute(): ?string
    {
        return $this->canonicalRoute;
    }

    /**
     * Get site slug
     */
    #[Getter]
    public function slug(): ?string
    {
        return $this->slug;
    }

    /**
     * Get site languages
     */
    #[Getter]
    public function languages(): Languages
    {
        return $this->languages ??= $this->app()->getService(Languages::class);
    }

    /**
     * Get site templates
     */
    #[Getter]
    public function templates(): Templates
    {
        return $this->templates ??= $this->app()->getService(Templates::class);
    }

    /**
     * Get site users
     */
    #[Getter]
    public function users(): Users
    {
        return $this->users ??= $this->app()->getService(Users::class);
    }

    /**
     * Return defined schemes
     */
    public function schemes(): Schemes
    {
        return $this->app()->schemes();
    }

    /**
     * Get the current page of the site
     */
    #[Getter]
    public function currentPage(): ?Page
    {
        return $this->currentPage;
    }

    /**
     * Get site route aliases
     *
     * @return array<string, string>
     */
    #[Getter]
    public function routeAliases(): array
    {
        return $this->routeAliases;
    }

    /**
     * Get site metadata
     */
    #[Getter]
    public function metadata(): MetadataCollection
    {
        if (isset($this->metadata)) {
            return $this->metadata;
        }

        $defaults = [
            'charset'   => $this->config->getString('system.charset'),
            'generator' => $this->config->getBool('system.metadata.setGenerator') ? 'Formwork' : null,
        ];

        $data = array_filter([...$defaults, ...$this->data['metadata']]);

        return $this->metadata = new MetadataCollection($data);
    }

    /**
     * Get site last modified time
     */
    #[Getter]
    public function lastModifiedTime(): ?int
    {
        if ($this->contentPath === null) {
            return null;
        }
        return $this->lastModifiedTime = FileSystem::lastModifiedTime($this->contentPath);
    }

    /**
     * Return whether site has been modified since given time
     */
    public function modifiedSince(int $time): bool
    {
        if ($this->contentPath === null) {
            return false;
        }
        return FileSystem::directoryModifiedSince($this->contentPath, $time);
    }

    /**
     * Return whether the page is site
     */
    public function isSite(): bool
    {
        return true;
    }

    /**
     * Return whether the page is the index page
     */
    public function isIndexPage(): bool
    {
        return false;
    }

    /**
     * Return whether the page is the error page
     */
    public function isErrorPage(): bool
    {
        return false;
    }

    /**
     * Return whether the page is deletable
     */
    public function isDeletable(): bool
    {
        return false;
    }

    /**
     * Return a PageCollection containing site pages
     */
    public function pages(): PageCollection
    {
        return $this->children();
    }

    /**
     * Return whether site has pages
     */
    public function hasPages(): bool
    {
        return $this->hasChildren();
    }

    /**
     * Retrieve page from the storage creating a new one if not existing
     *
     * @param string|null $language Code of the language to retrieve the page in, or `null` for the one already loaded or the current one
     */
    public function retrievePage(string $path, ?string $language = null): Page
    {
        $page = $this->storage[$path] ?? null;

        // A page has the content of a single language, so it takes the place of the one already loaded in another language
        if ($page === null || ($language !== null && (string) $page->language() !== $language)) {
            $page = $this->pageFactory->make(['site' => $this, 'path' => $path, 'language' => $language]);
        }

        return $this->storage[$path] = $page;
    }

    /**
     * Retrieve all pages from the given directory
     */
    public function retrievePages(string $path, bool $recursive = false): PageCollection
    {
        /**
         * @var array<string, Page>
         */
        $pages = [];

        foreach (FileSystem::listDirectories($path, includeEmpty: false) as $dir) {
            $pagePath = FileSystem::joinPaths($path, $dir, '/');

            if ($dir[0] !== '_') {
                $page = $this->retrievePage($pagePath);

                if ($page->hasContentFile()) {
                    $pages[$page->route() ?? ''] = $page;
                }

                if ($recursive) {
                    $pages = [...$pages, ...$this->retrievePages($pagePath, recursive: true)->toArray()];
                }
            }
        }

        $pageCollection = $this->pageCollectionFactory->make($pages);

        return $pageCollection->sortBy('relativePath');
    }

    /**
     * Find page from route
     */
    public function findPage(string $route): ?Page
    {
        if ($route === '/') {
            return $this->indexPage();
        }

        $components = explode('/', trim($route, '/'));
        $path = $this->contentPath;

        if ($path === null) {
            return null;
        }

        foreach ($components as $component) {
            $found = false;
            foreach (FileSystem::listDirectories($path, includeEmpty: false) as $dir) {
                if (preg_replace(Page::NUM_REGEX, '', $dir) === $component) {
                    $path .= FileSystem::joinPaths($dir, '/');
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return null;
            }
        }

        return $this->retrievePage($path);
    }

    /**
     * Get site index page
     *
     * @throws PageNotFoundException If the site index page cannot be found
     */
    public function indexPage(): Page
    {
        return $this->findPage($this->config->getString('system.pages.index'))
            ?? throw new PageNotFoundException('Site index page not found');
    }

    /**
     * Return or render site error page
     *
     * @throws PageNotFoundException If the site error page cannot be found
     */
    public function errorPage(): Page
    {
        return $this->findPage($this->config->getString('system.pages.error'))
            ?? throw new PageNotFoundException('Site error page not found');
    }

    /**
     * Return alias of a given route
     */
    public function resolveRouteAlias(string $route): ?string
    {
        return $this->routeAliases[$route] ?? null;
    }

    /**
     * Set and return site current page
     */
    #[Setter]
    public function setCurrentPage(Page $page): Page
    {
        return $this->currentPage = $page;
    }

    /**
     * Get site files
     */
    #[Getter]
    public function files(): FileCollection
    {
        if (isset($this->files)) {
            return $this->files;
        }

        $files = [];

        $path = $this->config->getString('system.files.paths.site');

        if (FileSystem::isDirectory($path, assertExists: false)) {
            foreach (FileSystem::listFiles($path) as $file) {
                $extension = '.' . FileSystem::extension($file);
                if (str_ends_with($file, $this->config->getString('system.files.metadataExtension'))) {
                    continue;
                }
                if (in_array($extension, $this->config->getArray('system.files.allowedExtensions', []), true)) {
                    $files[] = $this->app()->getService(FileFactory::class)->make(FileSystem::joinPaths($path, $file));
                }
            }
        }

        return $this->files = new FileCollection($files);
    }

    /**
     * Load site dependencies
     *
     * @internal
     */
    public function load(): void {}

    #[Getter]
    public function scheme(): Scheme
    {
        return $this->scheme ??= $this->app()->schemes()->get('config.site');
    }

    /**
     * Set languages
     *
     * @param array{available: list<string>, httpPreferred: bool, default?: string} $config
     */
    #[Setter]
    protected function setLanguages(array $config): void
    {
        $this->data['languages'] = $config;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    #[Setter]
    protected function setMetadata(array $metadata): void
    {
        $this->data['metadata'] = $metadata;
    }

    /**
     * Set site path
     */
    #[Setter]
    protected function setPath(string $path): void
    {
        $this->path = $this->data['path'] = $path;
    }

    /**
     * Set site content path
     */
    #[Setter]
    protected function setContentPath(string $path): void
    {
        $this->contentPath = FileSystem::normalizePath($path . '/');
    }

    /**
     * Load site aliases
     *
     * @param array<string, string> $aliases
     */
    #[Setter]
    protected function setRouteAliases(array $aliases): void
    {
        foreach ($aliases as $from => $to) {
            $this->routeAliases[trim((string) $from, '/')] = Str::wrap((string) $to, '/');
        }
        $this->data['routeAliases'] = $this->routeAliases;
    }

    /**
     * Site storage
     *
     * @return array<string, Page>
     */
    protected function storage(): array
    {
        return $this->storage;
    }
}
