<?php

namespace Formwork\Model;

use BadMethodCallException;
use Formwork\Cms\App;
use Formwork\Data\Attributes\Getter;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataMultipleGetter;
use Formwork\Data\Traits\DataMultipleSetter;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Schemes\Scheme;
use Formwork\Utils\Arr;
use LogicException;

/**
 * @template TData of array<string, mixed> = array<string, mixed>
 */
class Model implements Arrayable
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
     * Model fields
     */
    protected FieldCollection $fields;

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
     * Return the model identifier
     */
    public function getModelIdentifier(): string
    {
        return static::MODEL_IDENTIFIER;
    }

    /**
     * Return the model scheme
     */
    #[Getter]
    public function scheme(): Scheme
    {
        return $this->scheme;
    }

    /**
     * Return the model fields
     *
     * The field collection is created lazily and cached for the lifetime of the model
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

        return $this->fields;
    }

    /**
     * Return whether a key is present
     */
    public function has(string $key): bool
    {
        if (isset($this->dataGetters()[$key])) {
            return true;
        }
        if ($this->fields()->has($key)) {
            return true;
        }
        return Arr::has($this->data, $key);
    }

    /**
     * Get data by key returning a default value if key is not present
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
        if ($this->fields()->has($key)) {
            /** @var Field */
            $field = $this->fields()->get($key);

            // If defined use the value returned by `return()`
            if ($field->hasMethod('return')) {
                return $field->return();
            }

            return $field->value();
        }

        // Get values from data
        return Arr::get($this->data, $key, $default);
    }

    /**
     * Set a data value by key
     *
     * This method updates both the data array and the corresponding field
     * (if it exists). The field's validation may transform the value before
     * it's stored in the data array.
     */
    public function set(string $key, mixed $value): void
    {
        if ($setter = $this->dataSetters()[$key] ?? null) {
            match ($setter['type']) {
                'property' => $this->{$setter['name']} = $value,
                'method'   => $this->{$setter['name']}($value),
            };
            return;
        }

        if (isset($this->dataGetters()[$key])) {
            throw new LogicException(sprintf('Cannot set getter-only key "%s"', $key));
        }

        // Set value in the corresponding field if exists
        // Note: This updates the field in $this->fields, which may not be
        // the same instance as a cloned field collection used elsewhere
        if (isset($this->fields) && $this->fields()->has($key)) {
            /** @var Field */
            $field = $this->fields()->get($key);
            $field->set('value', $value);
            $field->validate();

            // Update value according to field validation
            $value = $field->value();
        }

        Arr::set($this->data, $key, $value);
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
     * Return the model data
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
}
