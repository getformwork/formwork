<?php

namespace Formwork\Content;

use BadMethodCallException;
use Formwork\App;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataMultipleGetter;
use Formwork\Data\Traits\DataMultipleSetter;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\Types\UploadField;
use Formwork\Schemes\Scheme;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use LogicException;

/**
 * Base class of pages, users, files, items and site: it holds data with the fields of a scheme
 *
 * @template TData of array<string, mixed> = array<string, mixed>
 */
abstract class Model implements Arrayable
{
    /**
     * @use DataMultipleGetter<TData>
     */
    use DataMultipleGetter;

    /**
     * @use DataMultipleSetter<TData>
     */
    use DataMultipleSetter;

    /**
     * Identifier used to reference the model
     */
    protected const string MODEL_IDENTIFIER = 'model';

    /**
     * Model data
     *
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * Application instance
     */
    protected App $app;

    /**
     * Model scheme
     */
    protected Scheme $scheme;

    /**
     * Keys set since the model was loaded
     *
     * @var array<string, true>
     */
    protected array $modified = [];

    /**
     * @param list<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        if ($this->has($name)) {
            return $this->get($name);
        }

        throw new BadMethodCallException(sprintf('Call to undefined method %s::%s()', static::class, $name));
    }

    /**
     * Get the default values of the keys which are not fields of the scheme
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [];
    }

    /**
     * Get the model identifier
     */
    public function getModelIdentifier(): string
    {
        return static::MODEL_IDENTIFIER;
    }

    /**
     * Get the model scheme
     */
    #[Getter]
    public function scheme(): Scheme
    {
        return $this->scheme;
    }

    /**
     * Get the model fields with the current values
     *
     * The fields are created again at every call, and changing them does not change the model: to change a value use `set()`.
     * To read a value use `get()`, which creates only the field needed
     */
    #[Getter]
    public function fields(): FieldCollection
    {
        $fields = $this->scheme()->fields();
        $fields->setModel($this);
        $fields->setValues($this->data);
        return $fields;
    }

    /**
     * Check if a key is present
     */
    public function has(string $key): bool
    {
        if (isset($this->dataGetters()[$key])) {
            return true;
        }
        if ($this->scheme()->hasField($key)) {
            return true;
        }
        return Arr::has($this->data, $key) || array_key_exists($key, static::defaults());
    }

    /**
     * Get a value by key, or the given default value if the key is not present
     *
     * Values are read from the getters first, then from the scheme fields and lastly from the raw data
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if ($getter = $this->dataGetters()[$key] ?? null) {
            return match ($getter['type']) {
                'property' => $this->{$getter['name']} ?? $default,
                'method'   => $this->{$getter['name']}(),
            };
        }

        // Get values from fields
        if (($field = $this->field($key)) !== null) {
            return $field->toValue();
        }

        // Get values from data
        return Arr::get($this->data, $key, static::defaults()[$key] ?? $default);
    }

    /**
     * Set a value by key
     *
     * The value is converted by the corresponding field, if any, but it is not validated
     *
     * @throws LogicException If the key can only be read
     */
    public function set(string $key, mixed $value): void
    {
        if ($setter = $this->dataSetters()[$key] ?? null) {
            match ($setter['type']) {
                'property' => $this->{$setter['name']} = $value,
                'method'   => $this->{$setter['name']}($value),
            };
        } elseif (isset($this->dataGetters()[$key])) {
            throw new LogicException(sprintf('Cannot set getter-only key "%s"', $key));
        } else {
            $field = $this->field($key);
            $field?->set('value', $value);
            Arr::set($this->data, $key, $field === null ? $value : $field->value());
        }

        $this->modified[$key] = true;
    }

    /**
     * Validate the values of the fields and store them as they should be saved
     *
     * @param bool $onlyModified Whether to validate only the values set since the model was loaded
     *
     * @throws ValidationException If a value is not valid
     *
     * @internal
     *
     * @since 3.0.0
     */
    public function validate(bool $onlyModified = false): void
    {
        $modifiedKeys = array_keys($this->modified);

        foreach ($this->scheme()->fieldNames() as $name) {
            // Keys with accessors are checked by their setters
            if (isset($this->dataSetters()[$name]) || isset($this->dataGetters()[$name])) {
                continue;
            }

            // A value is modified also by setting a part of it or the array containing it
            if ($onlyModified && !array_any($modifiedKeys, static fn(string $key): bool => str_starts_with("{$name}.", "{$key}.") || str_starts_with("{$key}.", "{$name}."))) {
                continue;
            }

            $field = $this->field($name);

            // Uploaded files are not part of the data
            if ($field === null || $field instanceof UploadField) {
                continue;
            }

            $field->validate();

            Arr::set($this->data, $name, $field->value());
            $this->modified[$name] = true;
        }
    }

    /**
     * Get the data to write in the file of the model
     *
     * The default values are written too, so that the model doesn't change with them, while empty values are left out if
     * there is no default one. If nothing has been set since the model was loaded, the data are returned as they are
     *
     * @return array<string, mixed>
     *
     * @internal
     *
     * @since 3.0.0
     */
    public function toStoredData(): array
    {
        if ($this->modified === []) {
            return $this->data;
        }

        $data = $this->data;
        $defaults = static::defaults();
        $emptyValues = [];

        foreach (array_keys([...$defaults, ...$this->scheme()->defaultValues()]) as $name) {
            $defaultValue = $this->scheme()->defaultValue($name, $defaults[$name] ?? null);
            $value = Arr::get($data, $name, $defaultValue);

            if (Constraint::isEmpty($value) && Constraint::isEmpty($defaultValue)) {
                $emptyValues[$name] = $value;
            } elseif ($this->scheme()->hasField($name)) {
                Arr::set($data, $name, $value);
            }
        }

        return Arr::exclude($data, Arr::undot($emptyValues));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = $this->data;

        foreach ($this->dataGetters() as $key => $accessor) {
            if ($accessor['export'] === false) {
                unset($data[$key]);
                continue;
            }

            $data[$key] = match ($accessor['type']) {
                'method'   => $this->{$accessor['name']}(),
                'property' => $this->{$accessor['name']} ?? null,
            };
        }

        ksort($data);

        return $data;
    }

    /**
     * Get the model data
     *
     * @return array<string, mixed>
     */
    #[Getter(export: false)]
    public function data(): array
    {
        return $this->data;
    }

    /**
     * Get the application instance
     *
     * @since 2.3.0
     */
    #[Getter(export: false)]
    protected function app(): App
    {
        return $this->app ?? App::instance();
    }

    /**
     * Get a value as it would be written in the data, without using getters and fields
     */
    protected function rawValue(string $key): mixed
    {
        return Arr::get($this->data, $key, $this->scheme()->defaultValue($key, static::defaults()[$key] ?? null));
    }

    /**
     * Create a field without the others
     */
    protected function field(string $name): ?Field
    {
        $field = $this->scheme()->field($name, FieldCollection::lazy($this));

        // Without a value the field uses its default one
        if (Arr::has($this->data, $name)) {
            $field?->set('value', Arr::get($this->data, $name));
        }

        return $field;
    }
}
