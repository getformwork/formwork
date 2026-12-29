<?php

namespace Formwork\Data;

use Formwork\Parsers\Json;
use Formwork\Utils\FileSystem;
use UnexpectedValueException;

/**
 * Stores values by key in a file
 */
class Registry
{
    /**
     * Stored registry entries
     *
     * @var array<string, mixed>
     */
    protected array $storage = [];

    /**
     * Whether the registry is loaded
     */
    protected bool $loaded = false;

    /**
     * Whether the registry is saved
     */
    protected bool $saved = false;

    public function __construct(
        protected readonly string $path,
    ) {}

    /**
     * Save the registry when the instance is destroyed
     */
    public function __destruct()
    {
        if ($this->isModified()) {
            $this->save();
        }
    }

    /**
     * Check if the registry has changes that are not saved yet
     *
     * @since 2.3.18
     */
    public function isModified(): bool
    {
        return $this->loaded && !$this->saved;
    }

    /**
     * Check if a key is in the registry
     */
    public function has(string $key): bool
    {
        $this->load();
        return array_key_exists($key, $this->storage);
    }

    /**
     * Get a value from the registry
     *
     * @throws UnexpectedValueException If the key is undefined
     */
    public function get(string $key): mixed
    {
        $this->load();
        if ($this->has($key)) {
            return $this->storage[$key];
        }
        throw new UnexpectedValueException(sprintf('Undefined key "%s"', $key));
    }

    /**
     * Set a value in the registry
     */
    public function set(string $key, mixed $value): void
    {
        $this->load();
        $this->storage[$key] = $value;
        $this->saved = false;
    }

    /**
     * Remove a value from the registry
     */
    public function remove(string $key): void
    {
        $this->load();
        if ($this->has($key)) {
            unset($this->storage[$key]);
            $this->saved = false;
        }
    }

    /**
     * Save the registry to its file
     */
    public function save(): void
    {
        $this->load();
        if (!FileSystem::isDirectory($directory = dirname($this->path), assertExists: false)) {
            FileSystem::createDirectory($directory, true);
        }
        Json::encodeToFile($this->storage, $this->path);
        $this->saved = true;
    }

    /**
     * Convert the registry to an array
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $this->load();
        return $this->storage;
    }

    /**
     * Load the registry from its file
     */
    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        if (FileSystem::exists($this->path)) {
            $this->storage = Json::parseFile($this->path);
        }
        $this->saved = true;
        $this->loaded = true;
    }
}
