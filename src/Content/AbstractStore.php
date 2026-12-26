<?php

namespace Formwork\Content;

use Formwork\Utils\Constraint;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Reads and writes documents kept in a folder, one for each file of the same format
 *
 * The ID of a document is the name of its file without the extension
 *
 * @internal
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

    /**
     * Status of the folder when it was read, and the IDs found in it
     *
     * @var array{status: string, ids: list<string>}|null
     */
    private ?array $folder = null;

    /**
     * Status of the files when they were read, and their data, by ID
     *
     * @var array<string, array{status: string, data: array<string, mixed>}>
     */
    private array $documents = [];

    public function __construct(
        private readonly string $path,
    ) {}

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

        $fileStatus = FileStatus::read($this->path);

        if ($fileStatus === null) {
            return [];
        }

        if ($this->folder !== null && $this->folder['status'] === $fileStatus->value) {
            return $this->folder['ids'];
        }

        $ids = [];

        foreach (FileSystem::listFiles($this->path) as $file) {
            if (FileSystem::extension($file) === static::EXTENSION) {
                $ids[] = FileSystem::name($file);
            }
        }

        sort($ids, SORT_STRING);

        $this->folder = $fileStatus->isStable ? ['status' => $fileStatus->value, 'ids' => $ids] : null;

        return $ids;
    }

    /**
     * Get the data of a document, or return `null` if it does not exist
     *
     * @return array<string, mixed>|null
     *
     * @phpstan-impure
     */
    public function find(string $id): ?array
    {
        // Searching among the existing IDs is case-sensitive on every file system and never leads outside the folder
        return in_array($id, $this->ids(), true) ? $this->read($id) : null;
    }

    /**
     * Get the data of all the documents by ID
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
     * Add a new document
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the ID cannot be used as file name or if the document already exists
     */
    public function insert(string $id, array $data): void
    {
        if (!Constraint::matchesRegex($id, self::ID_REGEX)) {
            throw new InvalidArgumentException(sprintf('Invalid document id "%s"', $id));
        }

        if (!FileSystem::isDirectory($this->path, assertExists: false)) {
            FileSystem::createDirectory($this->path, recursive: true);
        }

        // The file is checked instead of the IDs, as its name may not be distinguished by the case
        if (FileSystem::exists($this->file($id))) {
            throw new InvalidArgumentException(sprintf('Document "%s" already exists', $id));
        }

        FileSystem::write($this->file($id), $this->encode($data));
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
        clearstatcache();

        $statuses = '';

        foreach ($this->ids() as $id) {
            $fileStatus = FileStatus::read($this->file($id));

            if ($fileStatus === null || !$fileStatus->isStable) {
                return null;
            }

            $statuses .= "{$id}:{$fileStatus->value}\n";
        }

        return hash('sha256', $statuses);
    }

    /**
     * Get the data of a file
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
     * @throws UnexpectedValueException If the file does not contain a document
     *
     * @return array<string, mixed>
     */
    private function read(string $id): array
    {
        $file = $this->file($id);
        $fileStatus = FileStatus::read($file);

        if ($fileStatus !== null && ($this->documents[$id]['status'] ?? null) === $fileStatus->value) {
            return $this->documents[$id]['data'];
        }

        unset($this->documents[$id]);

        $data = $this->parse($file);

        if ($data !== [] && array_is_list($data)) {
            throw new UnexpectedValueException(sprintf('The document "%s" must contain keys and values', $file));
        }

        /** @var array<string, mixed> $data */
        if ($fileStatus?->isStable) {
            $this->documents[$id] = ['status' => $fileStatus->value, 'data' => $data];
        }

        return $data;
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
