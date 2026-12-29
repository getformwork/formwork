<?php

namespace Formwork\Schemes;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Fields\Exceptions\RecursionException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Fields\Layout\Layout;
use Formwork\Translations\Translations;
use Formwork\Utils\Arr;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Defines the options, layout and fields of a content type
 */
class Scheme implements Arrayable
{
    use DataArrayable;

    /**
     * @var array{
     *     title?: string,
     *     extend?: string,
     *     options?: array<string, mixed>,
     *     layout?: array<string, mixed>,
     *     fields?: array<string, mixed>
     * }
     */
    protected array $data = [];

    /**
     * Cached default values of the scheme fields
     *
     * @var array<string, mixed>
     *
     * @final
     */
    protected array $defaultValues = [];

    /**
     * Scheme IDs currently being extended
     *
     * @var array<string, true>
     */
    protected static array $extending = [];

    /**
     * Scheme options
     */
    protected readonly SchemeOptions $options;

    /**
     * @param array{
     *     title?: string,
     *     extend?: string,
     *     options?: array<string, mixed>,
     *     layout?: array<string, mixed>,
     *     fields?: array<string, mixed>
     * } $data
     *
     * @throws InvalidArgumentException If the extended scheme ID is invalid
     * @throws InvalidArgumentException If a scheme tries to extend itself
     * @throws RecursionException       If there is recursion in scheme extension
     */
    public function __construct(
        protected readonly string $id,
        array $data,
        protected readonly Translations $translations,
        protected readonly Schemes $schemes,
        protected readonly FieldFactory $fieldFactory,
    ) {
        $this->data = $data;

        if (isset($this->data['extend'])) {
            $this->extend($this->data['extend']);
        }

        $this->options = new SchemeOptions($this->data['options'] ?? []);
    }

    /**
     * Get the scheme options
     */
    public function options(): SchemeOptions
    {
        return $this->options;
    }

    /**
     * Get the scheme ID
     */
    public function id(): string
    {
        return $this->id;
    }

    /**
     * Get the scheme title
     */
    public function title(): string
    {
        return $this->translations->getCurrent()->interpolate($this->data['title'] ?? $this->id);
    }

    /**
     * Create a field collection from the scheme definition
     *
     * The returned collection is a new instance on each call
     *
     * @throws InvalidArgumentException If the type of a field does not exist
     */
    public function fields(): FieldCollection
    {
        $fieldCollection = new FieldCollection();

        $fieldCollection->setMultiple(Arr::map(
            $this->data['fields'] ?? [],
            fn($data, $name) => $this->fieldFactory->make($name, $data, $fieldCollection),
        ));

        $layout = new Layout($this->data['layout'] ?? ['sections' => [
            'default' => [
                'label'  => $this->data['title'] ?? 'default',
                'fields' => array_keys($this->data['fields'] ?? []),
            ],
        ]], $this->translations);

        $fieldCollection->setLayout($layout);

        return $fieldCollection;
    }

    /**
     * Create a single field from the scheme definition, or return `null` if the scheme does not have it
     *
     * Unlike `fields()`, the other fields are not created
     *
     * @param FieldCollection|null $parentCollection Collection containing the other fields of the scheme
     *
     * @throws InvalidArgumentException If the type of the field does not exist
     *
     * @since 3.0.0
     */
    public function field(string $name, ?FieldCollection $parentCollection = null): ?Field
    {
        $data = $this->data['fields'][$name] ?? null;

        return $data !== null ? $this->fieldFactory->make($name, $data, $parentCollection) : null;
    }

    /**
     * Check if the scheme has a field with the given name
     *
     * @since 3.0.0
     */
    public function hasField(string $name): bool
    {
        return isset($this->data['fields'][$name]);
    }

    /**
     * Get the directions by field from an option like `children.sort`, which has `asc` or `desc` for each field
     *
     * @throws UnexpectedValueException If a direction is not valid
     *
     * @return array<string, SORT_ASC|SORT_DESC>
     *
     * @since 3.0.0
     */
    public function sortOption(string $option): array
    {
        return Arr::map($this->options()->get($option, []), fn(mixed $direction, string $field): int => match ($direction) {
            'asc'   => SORT_ASC,
            'desc'  => SORT_DESC,
            default => throw new UnexpectedValueException(sprintf('Invalid option "%s.%s" in the scheme "%s", "asc" or "desc" expected', $option, $field, $this->id)),
        });
    }

    /**
     * Get the names of the scheme fields
     *
     * @return list<string>
     *
     * @since 3.0.0
     */
    public function fieldNames(): array
    {
        return array_keys($this->data['fields'] ?? []);
    }

    /**
     * Get the default values of the scheme fields
     *
     * The values depend only on the scheme. The ones given by an expression with `default@` are not included, as they are
     * the initial values of new elements
     *
     * Unlike `fields()`, the values are cached until the scheme is extended
     *
     * @throws InvalidArgumentException If the type of a field does not exist
     *
     * @return array<string, mixed>
     *
     * @since 2.4.0
     */
    public function defaultValues(): array
    {
        return Arr::map(
            Arr::reject($this->data['fields'] ?? [], static fn(array $data): bool => isset($data['default@'])),
            fn(array $data, string $name): mixed => $this->defaultValue($name),
        );
    }

    /**
     * Get the default value of a field, or the given one if the scheme does not have it
     *
     * Only the requested field is created, so a type which does not exist prevents only the use of its fields
     *
     * @throws InvalidArgumentException If the type of the field does not exist
     *
     * @since 3.0.0
     */
    public function defaultValue(string $name, mixed $default = null): mixed
    {
        $data = $this->data['fields'][$name] ?? null;

        if ($data === null) {
            return $default;
        }

        if (!array_key_exists($name, $this->defaultValues)) {
            $this->defaultValues[$name] = isset($data['default@']) ? null : $this->fieldFactory->make($name, $data)->defaultValue();
        }

        return $this->defaultValues[$name];
    }

    /**
     * Extend the scheme with another scheme
     *
     * @param Scheme|string $scheme Scheme instance or scheme ID to extend with
     *
     * @throws InvalidArgumentException If the scheme tries to extend itself
     * @throws InvalidArgumentException If the scheme ID is invalid or not found
     * @throws RecursionException       If there is recursion in scheme extension
     */
    public function extend(Scheme|string $scheme): void
    {
        $id = $scheme instanceof Scheme ? $scheme->id : $scheme;

        if ($id === $this->id) {
            throw new InvalidArgumentException(sprintf('Scheme "%s" cannot be extended by itself', $this->id));
        }

        if (isset(self::$extending[$this->id])) {
            throw new RecursionException(sprintf('Recursion in the extension of the scheme "%s". Extension chain: "%s"', $this->id, implode('" > "', [...array_keys(self::$extending), $this->id])));
        }

        self::$extending[$this->id] = true;

        try {
            $base = $scheme instanceof Scheme ? $scheme : $this->schemes->get($id);
            $this->extendWith($base->data);
        } finally {
            unset(self::$extending[$this->id]);
        }
    }

    /**
     * Extend the scheme with an array of data
     *
     * @param array{
     *     title?: string,
     *     extend?: string,
     *     options?: array<string, mixed>,
     *     layout?: array<string, mixed>,
     *     fields?: array<string, mixed>
     * } $data
     *
     * @since 2.3.0
     */
    public function extendWith(array $data): void
    {
        // @phpstan-ignore assign.propertyType
        $this->data = Arr::extend($data, $this->data);
        $this->defaultValues = [];
    }

    /**
     * Get the extended scheme, if any
     *
     * @since 2.3.0
     */
    public function getExtendedScheme(): ?Scheme
    {
        return isset($this->data['extend']) ? $this->schemes->get($this->data['extend']) : null;
    }

    /**
     * Check if the scheme extends another scheme
     *
     * @throws RecursionException If there is recursion in scheme extension
     *
     * @since 2.4.0
     */
    public function extendsScheme(Scheme|string $scheme): bool
    {
        $id = $scheme instanceof Scheme ? $scheme->id : $scheme;

        $extended = $this->getExtendedScheme();

        $visited = [$this->id => true];

        while ($extended instanceof Scheme) {
            $extendedId = $extended->id;

            if (isset($visited[$extendedId])) {
                throw new RecursionException(sprintf('Recursion in the extension of the scheme "%s". Extension chain: "%s"', $this->id, implode('" > "', array_keys($visited))));
            }

            if ($extendedId === $id) {
                return true;
            }

            $visited[$extendedId] = true;
            $extended = $extended->getExtendedScheme();
        }

        return false;
    }
}
