<?php

namespace Formwork\Assets;

use Formwork\Assets\Exceptions\AssetResolutionException;
use Formwork\Utils\Exceptions\FileNotFoundException;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;

/**
 * Resolves assets from their namespaces and collects them for output
 */
class Assets
{
    /**
     * Resolution paths for namespaced assets
     *
     * @var array<string, array{path: string, uri: string}>
     */
    protected array $resolutionPaths = [];

    /**
     * Asset collection
     */
    private readonly AssetCollection $collection;

    public function __construct()
    {
        $this->collection = new AssetCollection();
    }

    /**
     * Set the resolution paths of the assets
     *
     * @param array<string, array{path: string, uri: string}> $paths
     *
     * @since 2.3.0
     */
    public function setResolutionPaths(array $paths): void
    {
        foreach ($paths as $namespace => ['path' => $path, 'uri' => $uri]) {
            $this->resolutionPaths[$namespace] = [
                'path' => FileSystem::normalizePath($path),
                'uri'  => Uri::normalize(Str::append($uri, '/')),
            ];
        }
    }

    /**
     * Add an asset to the collection
     *
     * @param array<string, mixed> $meta Asset metadata
     *
     * @throws FileNotFoundException    If the asset file does not exist
     * @throws AssetResolutionException If the key is not valid or its namespace is not defined
     */
    public function add(string $key, array $meta = []): void
    {
        if (!$this->collection->has($key)) {
            $this->collection->set($key, $this->make($key, $meta));
        }
    }

    /**
     * Check if the collection has an asset with the given key
     *
     * @since 2.2.0
     */
    public function has(string $key): bool
    {
        return $this->collection->has($key);
    }

    /**
     * Get an asset, from the collection if it has been added
     *
     * @throws FileNotFoundException    If the asset file does not exist
     * @throws AssetResolutionException If the key is not valid or its namespace is not defined
     */
    public function get(string $key): Asset
    {
        return $this->collection->get($key) ?? $this->make($key);
    }

    /**
     * Get the stylesheets from the assets collection
     */
    public function stylesheets(): AssetCollection
    {
        return $this->collection->stylesheets();
    }

    /**
     * Get the scripts from the assets collection
     */
    public function scripts(): AssetCollection
    {
        return $this->collection->scripts();
    }

    /**
     * Get the images from the assets collection
     */
    public function images(): AssetCollection
    {
        return $this->collection->images();
    }

    /**
     * Resolve the path and the URI of an asset from its key, supporting the namespaced syntax
     *
     * @throws AssetResolutionException If the key is not valid or its namespace is not defined
     *
     * @return array{path: string, uri: string}
     *
     * @since 2.3.0
     */
    protected function resolve(string $key): array
    {
        if (str_starts_with($key, '@')) {
            if (!str_contains($key, '/')) {
                throw new AssetResolutionException(sprintf('Cannot resolve asset with key "%s": invalid namespaced syntax', $key));
            }

            [$namespace, $relativePath] = explode('/', Str::after($key, '@'), 2);
        } else {
            $namespace = 'template';
            $relativePath = $key;
        }

        if (isset($this->resolutionPaths[$namespace])) {
            ['path' => $path, 'uri' => $uri] = $this->resolutionPaths[$namespace];
            return [
                'path' => FileSystem::joinPaths($path, Path::resolve($relativePath, '/', DIRECTORY_SEPARATOR)),
                'uri'  => Path::join([$uri, Path::resolve($relativePath, '/')]),
            ];
        }

        throw new AssetResolutionException(sprintf('Cannot resolve asset with key "%s": namespace "%s" not defined', $key, $namespace));
    }

    /**
     * Create an asset from its key
     *
     * @param array<string, mixed> $meta Asset metadata
     *
     * @throws FileNotFoundException    If the asset file does not exist
     * @throws AssetResolutionException If the key is not valid or its namespace is not defined
     */
    private function make(string $key, array $meta = []): Asset
    {
        ['path' => $path, 'uri' => $uri] = $this->resolve($key);
        return new Asset($path, $uri, $meta);
    }
}
