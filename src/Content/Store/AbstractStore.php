<?php

namespace Formwork\Content\Store;

use Closure;
use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Parsers\Exceptions\ParseException;
use Formwork\Utils\Constraint;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;

/**
 * Reads and writes documents kept in a directory, one for each file of the same format
 *
 * The ID of a document is the name of its file without the extension
 *
 * @since 3.0.0
 */
abstract class AbstractStore
{
    /**
     * Extension of the files
     */
    protected const string EXTENSION = '';

    /**
     * IDs which can be used as file names
     */
    private const string ID_REGEX = '/^\w([\w.-]*\w)?$/';

    private readonly Reader $reader;

    /**
     * @param string $path Path of the directory, which is created with the first document if it does not exist
     */
    public function __construct(
        private readonly string $path,
    ) {
        $this->reader = new Reader();
    }

    /**
     * Get the IDs of all the documents, in alphabetical order
     *
     * @return list<string>
     *
     * @phpstan-impure
     */
    public function ids(): array
    {
        clearstatcache();

        return $this->reader->read($this->path, static function (string $path): array {
            $ids = [];

            foreach (FileSystem::listFiles($path) as $file) {
                if (FileSystem::extension($file) === static::EXTENSION) {
                    $ids[] = FileSystem::name($file);
                }
            }

            sort($ids, SORT_STRING);

            return $ids;
        }) ?? [];
    }

    /**
     * Get the data of a document, or return `null` if it does not exist
     *
     * @throws InvalidContentException If the document is not valid
     *
     * @return array<string, mixed>|null
     *
     * @phpstan-impure
     */
    public function find(string $id): ?array
    {
        // Searching among the existing IDs is case-sensitive on every file system and never leads outside the directory
        return in_array($id, $this->ids(), true) ? $this->read($id) : null;
    }

    /**
     * Get the data of all the documents by ID
     *
     * @param Closure(InvalidContentException): void|null $onError Function receiving the errors of the documents to skip. Without it they are thrown
     *
     * @throws InvalidContentException If a document is not valid and there is no function receiving the errors
     *
     * @return iterable<string, array<string, mixed>>
     */
    public function all(?Closure $onError = null): iterable
    {
        foreach ($this->ids() as $id) {
            try {
                $data = $this->read($id);
            } catch (InvalidContentException $e) {
                if ($onError === null) {
                    throw $e;
                }
                $onError($e);
                continue;
            }

            // The document may have been deleted in the meantime
            if ($data !== null) {
                yield $id => $data;
            }
        }
    }

    /**
     * Add a new document
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the ID cannot be used as file name or if the document already exists
     */
    public function insert(string $id, array $data): void
    {
        // The file is checked instead of the IDs, as its name may not be distinguished by the case
        if (FileSystem::exists($this->file($id))) {
            throw new InvalidArgumentException(sprintf('Document "%s" already exists', $id));
        }

        $this->updateOrInsert($id, $data);
    }

    /**
     * Replace all the data of a document
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the document does not exist
     */
    public function update(string $id, array $data): void
    {
        $this->assertExists($id);

        FileSystem::write($this->file($id), $this->encode($data));
    }

    /**
     * Replace all the data of a document, or add it if it does not exist
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the ID cannot be used as file name
     */
    public function updateOrInsert(string $id, array $data): void
    {
        if (!Constraint::matchesRegex($id, self::ID_REGEX)) {
            throw new InvalidArgumentException(sprintf('Invalid document id "%s"', $id));
        }

        if (!FileSystem::isDirectory($this->path, assertExists: false)) {
            FileSystem::createDirectory($this->path, recursive: true);
        }

        FileSystem::write($this->file($id), $this->encode($data));
    }

    /**
     * Delete a document
     *
     * @throws InvalidArgumentException If the document does not exist
     */
    public function delete(string $id): void
    {
        $this->assertExists($id);

        FileSystem::delete($this->file($id));
    }

    /**
     * Get a string which changes every time the documents do, or `null` if the changes cannot be detected at the moment
     *
     * @phpstan-impure
     */
    public function revision(): ?string
    {
        return $this->reader->revision(array_map($this->file(...), $this->ids()));
    }

    /**
     * Get the data of a file
     *
     * @throws ParseException If the content of the file is not valid
     *
     * @return array<mixed>
     */
    abstract protected function parse(string $file): array;

    /**
     * Get the content of a file from its data
     *
     * @param array<string, mixed> $data
     */
    abstract protected function encode(array $data): string;

    /**
     * Read a document, or return `null` if it has been deleted
     *
     * @throws InvalidContentException If the file does not contain a document
     *
     * @return array<string, mixed>|null
     */
    private function read(string $id): ?array
    {
        return $this->reader->read($this->file($id), function (string $file): array {
            $data = $this->parse($file);

            if ($data !== [] && array_is_list($data)) {
                throw new InvalidContentException(sprintf('The document "%s" must contain keys and values', $file), $file);
            }

            /** @var array<string, mixed> $data */
            return $data;
        });
    }

    /**
     * @throws InvalidArgumentException If the document does not exist
     */
    private function assertExists(string $id): void
    {
        if (!in_array($id, $this->ids(), true)) {
            throw new InvalidArgumentException(sprintf('Document "%s" not found', $id));
        }
    }

    private function file(string $id): string
    {
        return FileSystem::joinPaths($this->path, "{$id}." . static::EXTENSION);
    }
}
