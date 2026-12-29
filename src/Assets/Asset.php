<?php

namespace Formwork\Assets;

use Formwork\Utils\Exceptions\FileNotFoundException;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Uri;

/**
 * Represents a single asset file, such as a stylesheet or script
 */
class Asset
{
    /**
     * Asset file path
     */
    private readonly string $path;

    /**
     * Asset URI
     */
    private readonly string $uri;

    /**
     * Asset version (based on last modification time)
     */
    private string $version;

    /**
     * Asset integrity hash
     */
    private string $integrityHash;

    /**
     * Asset MIME type
     */
    private string $mimeType;

    /**
     * @param array<string, mixed> $meta Asset metadata
     *
     * @throws FileNotFoundException If the asset file is not found
     */
    public function __construct(string $path, string $uri, private array $meta = [])
    {
        $this->path = FileSystem::normalizePath($path);
        $this->uri = Uri::normalize($uri);

        if (!FileSystem::isFile($this->path, assertExists: false)) {
            throw new FileNotFoundException(sprintf('Asset file "%s" not found', $this->path));
        }
    }

    /**
     * Get the asset path
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Get the asset URI
     *
     * @param bool $includeVersion Whether to add the version to the URI
     */
    public function uri(bool $includeVersion = false): string
    {
        $uri = $this->uri;
        if ($includeVersion) {
            $uri .= "?v={$this->version()}";
        }
        return $uri;
    }

    /**
     * Get the asset version
     */
    public function version(): string
    {
        return $this->version ??= dechex(FileSystem::lastModifiedTime($this->path));
    }

    /**
     * Get the asset integrity hash
     */
    public function integrityHash(): string
    {
        return $this->integrityHash ??= 'sha256-' . base64_encode(hash('sha256', FileSystem::read($this->path), true));
    }

    /**
     * Get the asset MIME type
     */
    public function mimeType(): string
    {
        return $this->mimeType ??= FileSystem::mimeType($this->path);
    }

    /**
     * Get the asset content
     */
    public function content(): string
    {
        return FileSystem::read($this->path);
    }

    /**
     * Get the asset content as a base64 encoded string
     */
    public function toBase64(): string
    {
        return "data:{$this->mimeType()};base64," . base64_encode($this->content());
    }

    /**
     * Get the asset metadata value by key
     *
     * @since 2.2.0
     */
    public function getMeta(string $key, mixed $default = null): mixed
    {
        return $this->meta[$key] ?? $default;
    }
}
