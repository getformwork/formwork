<?php

namespace Formwork\Content;

use Formwork\Collections\Criteria;
use Formwork\Config\Config;
use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Content\Store\AbstractStore;
use Formwork\Content\Store\JsonStore;
use Formwork\Content\Store\YamlStore;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Schemes\Schemes;
use Formwork\Services\Attributes\Service;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use LogicException;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use UnexpectedValueException;

/**
 * Represents a content type defined only by the scheme `content.<name>`, without any code
 *
 * The scheme defines the format of the files with `store` and the order of the entries with `sort`. Entries whose file is
 * not valid are skipped by collections and queries
 *
 * @since 3.0.0
 *
 * @extends ContentType<Entry, EntryCollection>
 */
class Entries extends ContentType
{
    /**
     * Entries already created by ID
     *
     * @var array<string, Entry>
     */
    private array $created = [];

    /**
     * Files of the entries
     */
    private readonly AbstractStore $store;

    /**
     * @throws UnexpectedValueException If the format of the files is not valid
     */
    public function __construct(
        string $name,
        private readonly Config $config,
        Schemes $schemes,
        #[Service('cache.queries')]
        ?CacheInterface $cache = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($name, $schemes, $cache, $logger);

        $format = $this->scheme()->options()->get('store', 'yaml');

        $this->store = match ($format) {
            'yaml'  => new YamlStore($this->path()),
            'json'  => new JsonStore($this->path()),
            default => throw new UnexpectedValueException(sprintf('Invalid option "store" in the scheme "%s", "yaml" or "json" expected', $this->scheme()->id())),
        };
    }

    /**
     * Get the path of the directory with the files of the entries
     */
    public function path(): string
    {
        return FileSystem::joinPaths($this->config->getString('system.content.path'), $this->name());
    }

    /**
     * Get an entry by ID, or return `null` if it does not exist
     *
     * @throws InvalidContentException If the file of the entry is not valid
     */
    public function find(string $id): ?Entry
    {
        if (isset($this->created[$id])) {
            return $this->created[$id];
        }

        $data = $this->store->find($id);

        return $data !== null ? $this->created[$id] = new Entry($data, $id, $this) : null;
    }

    /**
     * Create a new entry, which is not written until it is saved
     *
     * @param array<string, mixed> $data
     * @param string|null          $id   Name of the file without the extension. By default it is obtained from the title when the entry is saved
     */
    public function create(array $data = [], ?string $id = null): Entry
    {
        $entry = new Entry([], $id, $this);
        $entry->setMultiple($data);

        return $entry;
    }

    /**
     * Save an entry
     *
     * @throws InvalidValueException If another entry has the same id
     * @throws LogicException        If the entry has neither an id nor a title to obtain it from
     * @throws ValidationException   If a modified value, or any value if the entry is new, is not valid
     */
    public function save(Entry $entry): void
    {
        $id = $entry->id();

        // Files may not be distinguished by the case of their names
        $existingId = $id !== null ? array_find($this->store->ids(), static fn(string $existingId): bool => strcasecmp($existingId, $id) === 0) : null;

        if ($existingId !== null && $this->find($existingId) !== $entry) {
            throw new InvalidValueException(sprintf('The id "%s" is already used by another entry of "%s"', $id, $this->name()), 'alreadyExists');
        }

        $entry->validate(onlyModified: $existingId !== null);

        $id ??= $this->newId($entry);

        $data = $entry->toStoredData();

        if ($existingId === null) {
            $this->store->insert($id, $data);
        } else {
            $this->store->update($id, $data);
        }

        if ($entry->id() === null) {
            $entry->set('id', $id);
        }

        $this->created[$id] = $entry;
    }

    /**
     * Delete an entry
     *
     * @throws LogicException If the entry has not been saved
     */
    public function delete(Entry $entry): void
    {
        $id = $entry->id() ?? throw new LogicException('Cannot delete an entry which has not been saved');

        $this->store->delete($id);

        unset($this->created[$id]);
    }

    /**
     * Create a query on the entries, sorted as defined by the scheme if no order is given
     *
     * @throws UnexpectedValueException If a direction in the scheme is not valid
     */
    public function query(): Query
    {
        return new Query($this, $this->scheme()->sortOption('sort'));
    }

    /**
     * Count all the entries without reading them, so including the ones whose file is not valid
     */
    public function count(?Criteria $criteria = null): int
    {
        return $criteria === null ? count($this->store->ids()) : parent::count($criteria);
    }

    protected function collect(array $references): EntryCollection
    {
        return new EntryCollection(iterator_to_array($this->findEach($references, $this->find(...))));
    }

    protected function field(array $item, string $name): ?Field
    {
        return $name !== 'id' ? parent::field($item, $name) : null;
    }

    protected function revision(): ?string
    {
        return $this->store->revision();
    }

    protected function context(array $fields): array
    {
        return [
            'path'  => $this->path(),
            'dates' => [
                $this->config->getString('system.date.dateFormat'),
                $this->config->getString('system.date.datetimeFormat'),
                date_default_timezone_get(),
            ],
            'schemes' => $this->schemesRevision([$this->scheme()]),
        ];
    }

    protected function read(): iterable
    {
        foreach ($this->store->all($this->addError(...)) as $id => $data) {
            yield $id => [...Arr::undot($data), 'id' => (string) $id];
        }
    }

    /**
     * Get the first available ID for a new entry from its title
     *
     * @throws LogicException If the entry has no title
     */
    private function newId(Entry $entry): string
    {
        $title = $entry->get('title');
        $slug = is_scalar($title) ? Str::slug((string) $title) : '';

        if ($slug === '') {
            throw new LogicException(sprintf('Cannot save an entry of "%s" with neither an id nor a title', $this->name()));
        }

        $id = $slug;
        $counter = 1;

        while (in_array($id, $this->store->ids(), true)) {
            $counter++;
            $id = "{$slug}-{$counter}";
        }

        return $id;
    }
}
