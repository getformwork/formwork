<?php

namespace Formwork\Content;

use Formwork\Config\Config;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Services\Attributes\Service;
use Formwork\Templates\Template;
use Formwork\Templates\TemplateFactory;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use LogicException;
use Psr\SimpleCache\CacheInterface;
use UnexpectedValueException;

/**
 * Content type defined only by the scheme `content.<name>`, without any code
 *
 * Each item is a file of the folder with the name of the content type. The scheme has the options `store`, which is the
 * format of the files, and `sort`, which are the fields the items are sorted by with their direction.
 *
 * With the option `route`, e.g. `/events/{id}/`, items have their own pages, rendered with the option `template`.
 *
 * @since 3.0.0
 *
 * @extends ContentType<Item, ItemCollection>
 */
class Items extends ContentType
{
    /**
     * Items already created by id
     *
     * @var array<string, Item>
     */
    private array $createdItems = [];

    /**
     * Fields used to compare the values by name, or `null` if the scheme does not have them
     *
     * @var array<string, Field|null>
     */
    private array $fields = [];

    /**
     * Files of the items
     */
    private readonly AbstractStore $store;

    /**
     * @throws UnexpectedValueException If the format of the files is not valid
     */
    public function __construct(
        string $name,
        private readonly Config $config,
        private readonly Schemes $schemes,
        private readonly TemplateFactory $templateFactory,
        #[Service('cache.queries')]
        ?CacheInterface $cache = null,
    ) {
        parent::__construct($name, $cache);

        $format = $this->scheme()->options()->get('store', 'yaml');

        $this->store = match ($format) {
            'yaml'  => new YamlStore($this->path()),
            'json'  => new JsonStore($this->path()),
            default => throw new UnexpectedValueException(sprintf('Invalid option "store" in the scheme "%s", "yaml" or "json" expected', $this->scheme()->id())),
        };
    }

    /**
     * Get the scheme of the items
     */
    public function scheme(): Scheme
    {
        return $this->schemes->get("content.{$this->name()}");
    }

    /**
     * Get the path of the folder with the files of the items
     */
    public function path(): string
    {
        return FileSystem::joinPaths($this->config->getString('system.content.path'), $this->name());
    }

    /**
     * Get the route of the items with the parameter `{id}`, or `null` if they do not have their own pages
     *
     * @throws UnexpectedValueException If the route has no parameter `{id}`
     */
    public function route(): ?string
    {
        $route = $this->scheme()->options()->get('route');

        if ($route === null) {
            return null;
        }

        if (!is_string($route) || !str_contains($route, '{id}')) {
            throw new UnexpectedValueException(sprintf('Invalid option "route" in the scheme "%s", a route with the parameter "{id}" expected', $this->scheme()->id()));
        }

        return Str::wrap($route, '/');
    }

    /**
     * Get the route of the item with the given id, or `null` if the items do not have their own pages
     *
     * @internal
     */
    public function routeOf(string $id): ?string
    {
        $route = $this->route();

        return $route !== null ? str_replace('{id}', $id, $route) : null;
    }

    /**
     * Get the template of the items, which by default has the name of the content type
     */
    public function template(): Template
    {
        return $this->templateFactory->make($this->scheme()->options()->get('template', $this->name()), $this->scheme());
    }

    public function find(string $id): ?Item
    {
        if (isset($this->createdItems[$id])) {
            return $this->createdItems[$id];
        }

        $data = $this->store->find($id);

        return $data !== null ? $this->createdItems[$id] = new Item($data, $id, $this) : null;
    }

    /**
     * Create a new item, which is not written until it is saved
     *
     * @param array<string, mixed> $data
     * @param string|null          $id   Name of the file without the extension. By default it is obtained from the title when the item is saved
     */
    public function create(array $data = [], ?string $id = null): Item
    {
        $item = new Item([], $id, $this);
        $item->setMultiple($data);

        return $item;
    }

    /**
     * Save an item
     *
     * @throws InvalidValueException If another item has the same id
     * @throws LogicException        If the item has neither an id nor a title to obtain it from
     * @throws ValidationException   If a modified value, or any value if the item is new, is not valid
     */
    public function save(Item $item): void
    {
        $id = $item->id();

        // Files may not be distinguished by the case of their names
        $existingId = $id !== null ? array_find($this->store->ids(), static fn(string $existingId): bool => strcasecmp($existingId, $id) === 0) : null;

        if ($existingId !== null && $this->find($existingId) !== $item) {
            throw new InvalidValueException(sprintf('The id "%s" is already used by another item of "%s"', $id, $this->name()), 'alreadyExists');
        }

        $data = $item->dataToSave(isNew: $existingId === null);

        $id ??= $this->newId($item);

        $this->store->write($id, $data);

        $item->markAsSaved($id);

        $this->createdItems[$id] = $item;
    }

    /**
     * Delete an item
     *
     * @throws LogicException If the item has not been saved
     */
    public function delete(Item $item): void
    {
        $id = $item->id() ?? throw new LogicException('Cannot delete an item which has not been saved');

        $this->store->delete($id);

        unset($this->createdItems[$id]);
    }

    public function count(): int
    {
        return count($this->store->ids());
    }

    /**
     * @internal
     */
    public function collect(Query $query): ItemCollection
    {
        $items = [];

        foreach ($query->ids() as $id) {
            // The item may have been deleted in the meantime
            if (($item = $this->find($id)) !== null) {
                $items[$id] = $item;
            }
        }

        return new ItemCollection($items);
    }

    /**
     * @internal
     */
    public function revision(): ?string
    {
        return $this->store->revision();
    }

    /**
     * Values depend on the scheme too
     *
     * @internal
     */
    public function context(array $fields): array
    {
        $context = ['path' => $this->path()];

        $names = array_values(array_unique(array_diff($fields, ['id'])));

        if ($names === []) {
            return $context;
        }

        $context['dates'] = [
            $this->config->getString('system.date.dateFormat'),
            $this->config->getString('system.date.datetimeFormat'),
            date_default_timezone_get(),
        ];

        $defaults = $this->defaultValues();

        if (in_array('*', $names, true)) {
            $context['defaults'] = $defaults;
            return $context;
        }

        foreach ($names as $name) {
            $field = $this->field($name);
            $context['fields'][$name] = [$field !== null ? $field::class : null, Arr::get($defaults, $name)];
        }

        return $context;
    }

    /**
     * Values are compared as defined by the type of their field
     *
     * @internal
     */
    public function comparable(array $item, string $field, mixed $value): mixed
    {
        $schemeField = $field !== 'id' ? $this->field($field) : null;

        return $schemeField !== null ? $schemeField->toComparable($value) : $value;
    }

    /**
     * Get the order given by the option `sort` of the scheme
     *
     * @internal
     *
     * @throws UnexpectedValueException If a direction is not valid
     */
    public function defaultSort(): array
    {
        return Arr::map($this->scheme()->options()->get('sort', []), fn(mixed $direction, string $field): int => match ($direction) {
            'asc'   => SORT_ASC,
            'desc'  => SORT_DESC,
            default => throw new UnexpectedValueException(sprintf('Invalid option "sort.%s" in the scheme "%s", "asc" or "desc" expected', $field, $this->scheme()->id())),
        });
    }

    protected function read(): iterable
    {
        $defaults = $this->defaultValues();

        foreach ($this->store->all() as $id => $data) {
            yield $id => [...Arr::override($defaults, Arr::undot($data)), 'id' => (string) $id];
        }
    }

    /**
     * Get the default values which can be used in queries
     *
     * @return array<string, mixed>
     */
    private function defaultValues(): array
    {
        return $this->withoutObjects(Item::defaultValuesFor($this->scheme()));
    }

    /**
     * Get a field used to compare the values
     */
    private function field(string $name): ?Field
    {
        if (!array_key_exists($name, $this->fields)) {
            $scheme = $this->scheme();
            $this->fields[$name] = $scheme->hasField($name) ? $scheme->field($name, new FieldCollection()) : null;
        }

        return $this->fields[$name];
    }

    /**
     * Get the first available id for a new item from its title
     *
     * @throws LogicException If the item has no title
     */
    private function newId(Item $item): string
    {
        $title = $item->get('title');
        $slug = is_scalar($title) ? Str::slug((string) $title) : '';

        if ($slug === '') {
            throw new LogicException(sprintf('Cannot save an item of "%s" with neither an id nor a title', $this->name()));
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
