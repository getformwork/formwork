<?php

namespace Formwork;

use Formwork\Collections\AbstractCollection;
use Formwork\Config\Config;
use Formwork\Content\ContentType;
use Formwork\Content\Model;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Files\FileCollection;
use Formwork\Files\FileFactory;
use Formwork\Metadata\MetadataCollection;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Pages\Pages;
use Formwork\Schemes\Scheme;
use Formwork\Users\UserCollection;
use Formwork\Users\Users;
use Formwork\Utils\Arr;
use Formwork\Utils\Path;
use Formwork\Utils\Uri;
use InvalidArgumentException;
use Stringable;

/**
 * Represents the site, with its settings, pages, users, files and other content
 */
class Site extends Model implements Stringable
{
    protected const string MODEL_IDENTIFIER = 'site';

    /**
     * Site metadata
     *
     * @final
     */
    protected MetadataCollection $metadata;

    /**
     * Site files
     */
    protected FileCollection $files;

    /**
     * Page being displayed, if any
     */
    protected ?Page $currentPage = null;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        array $data,
        protected readonly Config $config,
    ) {
        $this->data = Arr::undot($data);
    }

    public function __toString(): string
    {
        return (string) $this->title();
    }

    /**
     * Return a URI relative to the site
     *
     * @param bool|string $includeLanguage Whether to include the current language, or code of the language to include
     */
    public function uri(string $path = '', bool|string $includeLanguage = true): string
    {
        $segments = ['/', $path];

        if ($includeLanguage) {
            $languages = $this->app()->languages();

            $language = is_string($includeLanguage) ? $includeLanguage : $languages->current();

            $default = $languages->default();
            $preferred = $languages->preferred();

            if (($language !== null && $language !== $default) || ($preferred !== null && $preferred !== $default)) {
                $segments = ['/', (string) $language, ...$segments];
            }
        }

        return $this->app()->uri()->path(Path::join($segments));
    }

    /**
     * Get an absolute URI relative to the site
     */
    public function absoluteUri(string $path = '', bool|string $includeLanguage = true): string
    {
        return Uri::resolveRelative($this->uri($path, $includeLanguage), $this->app()->request()->absoluteUri());
    }

    /**
     * Get the pages of the first level, sorted as defined by the scheme of the pages
     */
    #[Getter(export: false)]
    public function pages(): PageCollection
    {
        return $this->app()->getService(Pages::class)->childrenOf(null);
    }

    /**
     * Get the page being displayed, if any
     */
    #[Getter(export: false)]
    public function currentPage(): ?Page
    {
        return $this->currentPage;
    }

    /**
     * Set and return the page being displayed
     */
    #[Setter]
    public function setCurrentPage(Page $page): Page
    {
        return $this->currentPage = $page;
    }

    /**
     * Get the users of the site
     */
    #[Getter(export: false)]
    public function users(): UserCollection
    {
        return $this->app()->getService(Users::class)->all();
    }

    /**
     * Get a type of content of the site by name, used to find, create, save and delete its items, e.g. `pages`
     *
     * @throws InvalidArgumentException If the content type is not defined
     *
     * @return ($name is 'pages' ? Pages : ($name is 'users' ? Users : ContentType<object, AbstractCollection<mixed>>))
     *
     * @since 3.0.0
     */
    public function content(string $name): ContentType
    {
        return $this->app()->contentTypes()->get($name);
    }

    /**
     * Get the site metadata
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
     * Get the site files
     */
    #[Getter]
    public function files(): FileCollection
    {
        return $this->files ??= $this->app()->getService(FileFactory::class)
            ->makeFromDirectory($this->config->getString('system.files.paths.site'));
    }

    #[Getter]
    public function scheme(): Scheme
    {
        return $this->scheme ??= $this->app()->schemes()->get('config.site');
    }

    /**
     * @param array<string, mixed> $metadata
     */
    #[Setter]
    protected function setMetadata(array $metadata): void
    {
        unset($this->metadata);
        $this->data['metadata'] = $metadata;
    }
}
