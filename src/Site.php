<?php

namespace Formwork;

use Formwork\Config\Config;
use Formwork\Content\Model;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Files\FileCollection;
use Formwork\Files\FileFactory;
use Formwork\Pages\MetadataCollection;
use Formwork\Schemes\Scheme;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use Stringable;

/**
 * Settings of the site: title, metadata, route aliases and the fields defined by its scheme
 */
class Site extends Model implements Stringable
{
    protected const string MODEL_IDENTIFIER = 'site';

    /**
     * Site metadata
     */
    protected MetadataCollection $metadata;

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
    ) {
        $this->fill($data);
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
        $base = $this->app()->request()->root();

        $segments = ['/', $path];

        if ($includeLanguage) {
            $languages = $this->app()->languages();

            $language = is_string($includeLanguage) ? $includeLanguage : $languages->current();

            $default = $languages->default();
            $preferred = $languages->preferred();

            if (($language !== null && $language !== $default) || ($preferred !== null && $preferred !== $default)) {
                $segments = [(string) $language, ...$segments];
            }
        }

        $path = Path::join([$base, ...$segments]);

        return Uri::make([], Path::isRelativeTo($path, $base) ? $path : $base);
    }

    /**
     * Get an absolute URI relative to the site
     */
    public function absoluteUri(string $path = '', bool|string $includeLanguage = true): string
    {
        return Uri::resolveRelative($this->uri($path, $includeLanguage), $this->app()->request()->absoluteUri());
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
     * Return alias of a given route
     */
    public function resolveRouteAlias(string $route): ?string
    {
        return $this->routeAliases[$route] ?? null;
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
        $this->data['metadata'] = $metadata;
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
}
