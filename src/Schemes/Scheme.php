<?php

namespace Formwork\Schemes;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Fields\Exceptions\RecursionException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Fields\Layout\Layout;
use Formwork\Translations\Translation;
use Formwork\Translations\Translations;
use Formwork\Utils\Arr;
use Formwork\Utils\Str;
use InvalidArgumentException;

/**
 * Defines the options, layout and fields of a content type
 */
class Scheme implements Arrayable
{
    use DataArrayable;

    /**
     * @var array{
     *     title?: array<string, string>|string,
     *     extend?: string,
     *     options?: array<string, mixed>,
     *     layout?: array<string, mixed>,
     *     fields?: array<string, mixed>
     * }
     */
    protected array $data = [];

    /**
     * Cached definitions of the scheme fields whose type exists
     *
     * Fields whose type does not exist are skipped
     *
     * @var array<string, array<string, mixed>>
     *
     * @final
     */
    protected array $fieldDefinitions;

    /**
     * Cached default values of the scheme fields
     *
     * @var array<string, mixed>
     *
     * @final
     */
    protected array $defaultValues;

    /**
     * Scheme IDs currently being extended
     *
     * @var array<string, true>
     */
    protected static array $extending = [];

    /**
     * Scheme path
     */
    protected string $path;

    /**
     * Scheme title
     */
    protected string $title;

    /**
     * Scheme options
     */
    protected SchemeOptions $options;

    /**
     * @param array{
     *     title?: array<string, string>|string,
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
        protected string $id,
        array $data,
        protected Translations $translations,
        protected Schemes $schemes,
        protected FieldFactory $fieldFactory,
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
        if (isset($this->title)) {
            return $this->title;
        }

        if (!isset($this->data['title'])) {
            return $this->title = $this->id;
        }

        $title = $this->data['title'];

        try {
            $title = $this->translate($title, $this->translations->getCurrent());
        } catch (InvalidArgumentException) {
            // Fall back to the first title available if the translation cannot be resolved
            if (is_array($title)) {
                $title = reset($title) ?: $this->id;
            }
        }

        return $this->title = $title;
    }

    /**
     * Create a field collection from the scheme definition
     *
     * The returned collection is a new instance on each call
     */
    public function fields(): FieldCollection
    {
        $fieldCollection = new FieldCollection();

        $fieldCollection->setMultiple(Arr::map(
            $this->fieldDefinitions(),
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
     * Create a single field from the scheme definition
     *
     * @param FieldCollection $parentFieldCollection Collection containing the other fields of the scheme
     *
     * @throws InvalidArgumentException If the scheme has no field with the given name
     *
     * @since 3.0.0
     */
    public function field(string $name, FieldCollection $parentFieldCollection): Field
    {
        if (!$this->hasField($name)) {
            throw new InvalidArgumentException(sprintf('Scheme "%s" has no field "%s"', $this->id, $name));
        }

        return $this->fieldFactory->make($name, $this->fieldDefinitions()[$name], $parentFieldCollection);
    }

    /**
     * Check if the scheme has a field with the given name
     *
     * @since 3.0.0
     */
    public function hasField(string $name): bool
    {
        return isset($this->fieldDefinitions()[$name]);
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
        return array_keys($this->fieldDefinitions());
    }

    /**
     * Get the default values of the scheme fields
     *
     * The values depend only on the scheme. The ones given by an expression with `default@` are not included, as they are
     * the initial values of new elements: in their place there are the default values of the type of the fields.
     *
     * Unlike `fields()`, the result is cached until the scheme is extended
     *
     * @return array<string, mixed>
     *
     * @since 2.4.0
     */
    public function defaultValues(): array
    {
        return $this->defaultValues ??= Arr::map($this->fieldDefinitions(), function (array $data, string $name): mixed {
            Arr::remove($data, 'default@');
            return $this->fieldFactory->make($name, $data)->defaultValue();
        });
    }

    /**
     * Get the names of the fields whose initial value is given by an expression with `default@`
     *
     * @return list<string>
     *
     * @since 3.0.0
     */
    public function initialValueNames(): array
    {
        return array_keys(Arr::filter($this->fieldDefinitions(), static fn(array $data): bool => isset($data['default@'])));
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
     *     title?: array<string, string>|string,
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
        unset($this->fieldDefinitions, $this->defaultValues);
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

    /**
     * Get the definitions of the scheme fields
     *
     * Fields whose type does not exist, for example because the plugin defining it has been removed, are skipped,
     * so their values are read as raw data
     *
     * @return array<string, array<string, mixed>>
     */
    protected function fieldDefinitions(): array
    {
        return $this->fieldDefinitions ??= Arr::filter(
            $this->data['fields'] ?? [],
            fn($data, $name) => $this->fieldFactory->supports($name, $data),
        );
    }

    /**
     * Translate a value
     */
    protected function translate(mixed $value, Translation $translation): mixed
    {
        $language = $translation->code();

        if (is_array($value)) {
            if (isset($value[$language])) {
                $value = $value[$language];
            } elseif ($value !== []) {
                // Fall back to the value of the fallback language, or to the first value available
                $value = $value[$this->translations->getFallback()->code()] ?? reset($value);
            }
        } elseif (!is_string($value)) {
            return $value;
        }

        // Safe interpolation (returns the placeholder if translation is not found)
        $interpolate = fn($value) => is_string($value)
            ? Str::interpolate($value, function (string $key) use ($translation): string {
                try {
                    return $translation->translate($key);
                } catch (InvalidArgumentException) {
                    return '{{' . $key . '}}';
                }
            })
            : $value;

        if (is_array($value)) {
            return Arr::map($value, $interpolate);
        }

        return $interpolate($value);
    }
}
