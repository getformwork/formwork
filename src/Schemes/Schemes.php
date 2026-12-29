<?php

namespace Formwork\Schemes;

use Formwork\Parsers\Yaml;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use InvalidArgumentException;

/**
 * Loads the available schemes and retrieves them by ID
 */
class Schemes
{
    /**
     * Schemes already created by ID
     *
     * @var array<string, Scheme>
     */
    protected array $schemes = [];

    /**
     * Paths of the scheme files by ID
     *
     * @var array<string, string>
     */
    protected array $paths = [];

    public function __construct(
        protected readonly SchemeFactory $schemeFactory,
    ) {}

    /**
     * Load a scheme
     */
    public function load(string $id, string $path): void
    {
        if (FileSystem::isReadable($path) && FileSystem::extension($path) === 'yaml') {
            $this->paths[$id] = $path;
            unset($this->schemes[$id]);
        }
    }

    /**
     * Load the scheme files from a path
     */
    public function loadFromPath(string $path): void
    {
        foreach (FileSystem::listRecursive($path, FileSystem::LIST_FILES) as $item) {
            $id = str_replace(DIRECTORY_SEPARATOR, '.', Str::beforeLast($item, '.'));
            $this->load($id, FileSystem::joinPaths($path, $item));
        }
    }

    /**
     * Check if a scheme with the given ID is available
     */
    public function has(string $id): bool
    {
        return isset($this->paths[$id]);
    }

    /**
     * Get the IDs of all the available schemes, without loading them
     *
     * @return list<string>
     *
     * @since 3.0.0
     */
    public function ids(): array
    {
        return array_keys($this->paths);
    }

    /**
     * Get a scheme by ID
     *
     * @throws InvalidArgumentException If the scheme ID is invalid or not found
     */
    public function get(string $id): Scheme
    {
        if (!$this->has($id)) {
            throw new InvalidArgumentException(sprintf('Invalid scheme "%s"', $id));
        }

        if (isset($this->schemes[$id])) {
            return $this->schemes[$id];
        }

        $data = Yaml::parseFile($this->paths[$id]);

        return $this->schemes[$id] = $this->schemeFactory->make($id, $data);
    }

    /**
     * Get multiple schemes by ID
     *
     * @param list<string> $ids
     *
     * @return array<string, Scheme>
     *
     * @since 2.3.0
     */
    public function getMultiple(array $ids): array
    {
        $schemes = [];
        foreach ($ids as $id) {
            $schemes[$id] = $this->get($id);
        }
        return $schemes;
    }

    /**
     * Get all the loaded schemes
     *
     * @return array<string, Scheme>
     *
     * @since 2.3.0
     */
    public function getAll(): array
    {
        return $this->getMultiple(array_keys($this->paths));
    }
}
