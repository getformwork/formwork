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
     * Values of the keys missing from the data, unless the corresponding scheme field has a default value which is not empty
     *
     * @var array<string, mixed>
     */
    protected const array DEFAULTS = [];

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
     * Model fields
     *
     * @final
     */
    protected FieldCollection $fields;

    /**
     * Fields created one at a time, as long as the whole collection is not needed
     *
     * @var array<string, Field>
     */
    protected array $singleFields = [];

    /**
     * Keys set since the model was loaded or saved
     *
     * @var array<string, true>
     */
    protected array $modifiedKeys = [];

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

    public function __clone()
    {
        // Fields are bound to the original model, so they are created again when needed
        unset($this->fields);
        $this->singleFields = [];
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
     * Get the model fields
     *
     * All the fields are created at the first call and cached for the lifetime of the model.
     * To read a value use `get()`, which creates only the field needed
     */
    #[Getter]
    public function fields(): FieldCollection
    {
        if (isset($this->fields)) {
            return $this->fields;
        }

        $this->fields = $this->scheme()->fields();
        $this->fields->setModel($this);
        $this->fields->setValues($this->data);

        foreach ($this->fields as $field) {
            $this->setMissingValue($field);
        }

        $this->singleFields = [];

        return $this->fields;
    }

    /**
     * Check if a key is present
     */
    public function has(string $key): bool
    {
        if (isset($this->dataGetters()[$key])) {
            return true;
        }
        if ($this->hasField($key)) {
            return true;
        }
        return Arr::has($this->data, $key) || array_key_exists($key, static::DEFAULTS);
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
        return Arr::get($this->data, $key, static::DEFAULTS[$key] ?? $default);
    }

    /**
     * Set a value by key
     *
     * The corresponding field, if any, converts the value to the one to store (for example a page to its route),
     * but does not validate it. Values are validated by `validate()` and before saving the model
     */
    public function set(string $key, mixed $value): void
    {
        if ($this->setWithSetter($key, $value)) {
            $this->modifiedKeys[$key] = true;
            $this->refreshFields($key);
            return;
        }

        $field = $this->field($key);

        if ($field !== null) {
            $field->set('value', $value);
            $value = $field->value();
        }

        Arr::set($this->data, $key, $value);

        $this->modifiedKeys[$key] = true;

        if ($field === null) {
            $this->refreshFields($key);
        }
    }

    /**
     * Fill the model with the data it is loaded from
     *
     * Unlike the ones given to `setMultiple()`, values are not converted by the fields and are not considered modified
     *
     * @param array<string, mixed> $data
     *
     * @throws LogicException If a key can only be read
     *
     * @internal
     *
     * @since 3.0.0
     */
    public function fill(array $data): void
    {
        foreach ($data as $key => $value) {
            if (!$this->setWithSetter($key, $value)) {
                Arr::set($this->data, $key, $value);
            }
        }
    }

    /**
     * Get the values of the keys missing from the data of the models with the given scheme
     *
     * They are the default values of the scheme fields, unless these are empty, and the ones defined by the model
     *
     * @return array<string, mixed>
     *
     * @internal
     *
     * @since 3.0.0
     */
    public static function defaultValuesFor(Scheme $scheme): array
    {
        $values = Arr::undot($scheme->defaultValues());

        foreach (static::DEFAULTS as $key => $value) {
            if (Constraint::isEmpty($values[$key] ?? null)) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    /**
     * Validate the values of all the fields and store them as they should be saved
     *
     * @throws ValidationException If a value is not valid
     *
     * @since 3.0.0
     */
    public function validate(): void
    {
        $this->validateFields($this->scheme()->fieldNames());
    }

    /**
     * Get the data to write when saving the model, after validating them
     *
     * All the values of a new model are validated, otherwise only the modified ones
     *
     * @param bool $isNew Whether the model is saved for the first time
     *
     * @throws ValidationException If a value is not valid
     *
     * @return array<string, mixed>
     *
     * @internal
     *
     * @since 3.0.0
     */
    public function dataToSave(bool $isNew): array
    {
        if ($isNew) {
            $this->setInitialValues();
            $this->validate();
        } else {
            $this->validateModified();
        }

        return $this->data;
    }

    /**
     * Consider the current values as saved
     *
     * @internal
     *
     * @since 3.0.0
     */
    public function markAsSaved(): void
    {
        $this->modifiedKeys = [];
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
     * Get the values of the keys missing from the data
     *
     * @return array<string, mixed>
     */
    protected function defaultValues(): array
    {
        return static::defaultValuesFor($this->scheme());
    }

    /**
     * Get a value as it would be written in the data, without using getters and fields
     */
    protected function rawValue(string $key): mixed
    {
        if (Arr::has($this->data, $key)) {
            return Arr::get($this->data, $key);
        }

        $value = $this->scheme()->defaultValues()[$key] ?? null;

        return Constraint::isEmpty($value) ? static::DEFAULTS[$key] ?? $value : $value;
    }

    /**
     * Check if the scheme has a field with the given name
     */
    protected function hasField(string $name): bool
    {
        return isset($this->fields)
            ? $this->fields->has($name)
            : $this->scheme()->hasField($name);
    }

    /**
     * Get a field without creating the others
     */
    protected function field(string $name): ?Field
    {
        if (isset($this->fields)) {
            return $this->fields->get($name);
        }

        if (isset($this->singleFields[$name])) {
            return $this->singleFields[$name];
        }

        if (!$this->scheme()->hasField($name)) {
            return null;
        }

        $field = $this->scheme()->field($name, FieldCollection::lazy($this));

        if (Arr::has($this->data, $name)) {
            $field->set('value', Arr::get($this->data, $name));
        }

        $this->setMissingValue($field);

        return $this->singleFields[$name] = $field;
    }

    /**
     * Validate the values set since the model was loaded or saved
     *
     * The other ones are not checked, so that a wrong value already present does not prevent the model from being saved
     *
     * @throws ValidationException If a value is not valid
     */
    protected function validateModified(): void
    {
        $this->validateFields(Arr::filter($this->scheme()->fieldNames(), fn(string $name): bool => $this->isModified($name)));
    }

    /**
     * Compute the initial values of a new model which have not been set, so that they are saved with it
     */
    protected function setInitialValues(): void
    {
        foreach ($this->scheme()->initialValueNames() as $name) {
            if (!$this->hasAccessor($name) && !Arr::has($this->data, $name)) {
                $this->set($name, $this->field($name)?->value());
            }
        }
    }

    /**
     * Check if the value of a field, or a part of it, has been set since the model was loaded or saved
     */
    protected function isModified(string $name): bool
    {
        return isset($this->modifiedKeys[$name])
            || array_any(array_keys($this->modifiedKeys), static fn(string $key): bool => str_starts_with($name, "{$key}.") || str_starts_with($key, "{$name}."));
    }

    /**
     * Set the value defined by the model to a field missing from the data and without a default value
     */
    private function setMissingValue(Field $field): void
    {
        $value = static::DEFAULTS[$field->name()] ?? null;

        if ($value !== null && !Arr::has($this->data, $field->name()) && Constraint::isEmpty($field->defaultValue())) {
            $field->set('value', $value);
        }
    }

    /**
     * Check if a key is read or set using a getter or a setter
     */
    private function hasAccessor(string $key): bool
    {
        return isset($this->dataSetters()[$key]) || isset($this->dataGetters()[$key]);
    }

    /**
     * Set a value using its setter, if any
     *
     * @throws LogicException If the key can only be read
     */
    private function setWithSetter(string $key, mixed $value): bool
    {
        if ($setter = $this->dataSetters()[$key] ?? null) {
            match ($setter['type']) {
                'property' => $this->{$setter['name']} = $value,
                'method'   => $this->{$setter['name']}($value),
            };
            return true;
        }

        if (isset($this->dataGetters()[$key])) {
            throw new LogicException(sprintf('Cannot set getter-only key "%s"', $key));
        }

        return false;
    }

    /**
     * Validate the fields with the given names and store their values
     *
     * @param array<string> $names
     *
     * @throws ValidationException If a value is not valid
     */
    private function validateFields(array $names): void
    {
        foreach ($names as $name) {
            // Keys with accessors are checked by their setters
            if ($this->hasAccessor($name)) {
                continue;
            }

            $field = $this->field($name);

            // Uploaded files are not part of the data
            if ($field === null || $field instanceof UploadField) {
                continue;
            }

            $value = Arr::get($this->data, $name);

            $field->validate();

            // Values missing or equal to the default ones are not stored, unless they have been set
            if ($this->isModified($name) || ($value !== null && $value !== $field->defaultValue())) {
                Arr::set($this->data, $name, $field->value());
            }
        }
    }

    /**
     * Update the fields after changing data without using them
     */
    private function refreshFields(string $key): void
    {
        $this->singleFields = [];

        if (!isset($this->fields)) {
            return;
        }

        foreach ($this->fields as $field) {
            $name = $field->name();

            if (($name === $key || str_starts_with($name, "{$key}.") || str_starts_with($key, "{$name}.")) && Arr::has($this->data, $name)) {
                $field->set('value', Arr::get($this->data, $name));
            }
        }
    }
}
