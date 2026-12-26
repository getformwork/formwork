<?php

namespace Formwork\Content;

use Formwork\Parsers\Yaml;
use Formwork\Utils\Constraint;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;

/**
 * Documents kept in a folder, one for each YAML file
 *
 * The id of a document is the name of its file without the extension, and it is up to the caller to choose it.
 *
 * @internal
 *
 * @since 3.0.0
 */
final readonly class YamlStore
{
    /**
     * Ids which can be used as file names
     */
    private const string ID_REGEX = '/^\w([\w.-]*\w)?$/';

    public function __construct(
        private string $path,
    ) {}

    /**
     * Get the ids of all the documents, in alphabetical order
     *
     * @return list<string>
     *
     * @phpstan-impure
     */
    public function ids(): array
    {
        if (!FileSystem::isDirectory($this->path, assertExists: false)) {
            return [];
        }

        $ids = [];

        foreach (FileSystem::listFiles($this->path) as $file) {
            if (FileSystem::extension($file) === 'yaml') {
                $ids[] = FileSystem::name($file);
            }
        }

        sort($ids, SORT_STRING);

        return $ids;
    }

    /**
     * Get the data of a document, or return `null` if it does not exist
     *
     * The id is searched among the existing ones, so that it is case-sensitive on every file system and never leads outside the folder
     *
     * @return array<string, mixed>|null
     *
     * @phpstan-impure
     */
    public function find(string $id): ?array
    {
        return in_array($id, $this->ids(), true) ? $this->read($id) : null;
    }

    /**
     * Get the data of all the documents by id
     *
     * @return iterable<string, array<string, mixed>>
     */
    public function all(): iterable
    {
        foreach ($this->ids() as $id) {
            yield $id => $this->read($id);
        }
    }

    /**
     * Write a document, replacing the one with the same id if any
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the id cannot be used as file name
     */
    public function write(string $id, array $data): void
    {
        if (!Constraint::matchesRegex($id, self::ID_REGEX)) {
            throw new InvalidArgumentException(sprintf('Invalid document id "%s"', $id));
        }

        if (!FileSystem::isDirectory($this->path, assertExists: false)) {
            FileSystem::createDirectory($this->path, recursive: true);
        }

        Yaml::encodeToFile($data, $this->file($id));
    }

    /**
     * Delete a document
     *
     * @throws InvalidArgumentException If the document does not exist
     */
    public function delete(string $id): void
    {
        if (!in_array($id, $this->ids(), true)) {
            throw new InvalidArgumentException(sprintf('Document "%s" not found', $id));
        }

        FileSystem::delete($this->file($id));
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $id): array
    {
        return (array) Yaml::parseFile($this->file($id));
    }

    private function file(string $id): string
    {
        return FileSystem::joinPaths($this->path, "{$id}.yaml");
    }
}
