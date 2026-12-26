<?php

namespace Formwork\Fields;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Content\Model;
use Formwork\Fields\Layout\Layout;
use Formwork\Http\Request;
use Formwork\Utils\Arr;
use ReflectionClass;

/**
 * Groups the fields of a model, scheme or form and sets their values
 *
 * @extends AbstractCollection<Field>
 */
#[Collection(dataType: Field::class, associative: true, mutable: true)]
class FieldCollection extends AbstractCollection
{
    /**
     * Fields layout
     */
    protected Layout $layout;

    /**
     * Fields model
     */
    protected ?Model $model = null;

    /**
     * Create a collection of the fields of a model which are loaded only when they are accessed
     *
     * The model is available without loading the fields
     *
     * @since 3.0.0
     */
    public static function lazy(Model $model): self
    {
        $reflectionClass = new ReflectionClass(self::class);

        $fieldCollection = $reflectionClass->newLazyProxy(static fn(): self => $model->fields());
        $reflectionClass->getProperty('model')->setRawValueWithoutLazyInitialization($fieldCollection, $model);

        return $fieldCollection;
    }

    /**
     * Set the fields layout
     */
    public function setLayout(Layout $layout): void
    {
        $this->layout = $layout;
    }

    /**
     * Get the fields layout
     */
    public function layout(): Layout
    {
        return $this->layout;
    }

    /**
     * Set the fields model
     */
    public function setModel(?Model $model): void
    {
        $this->model = $model;
    }

    /**
     * Get the fields model
     */
    public function model(): ?Model
    {
        return $this->model;
    }

    public function extract(string $key, mixed $default = null): array
    {
        return $this->everyItem()->get($key, $default)->toArray();
    }

    /**
     * Validate every field in the collection
     */
    public function validate(): static
    {
        $this->everyItem()->validate();
        return $this;
    }

    /**
     * Check if every field in the collection is valid
     */
    public function isValid(): bool
    {
        $valid = true;

        // Iterate all fields to ensure all validations are run
        foreach ($this as $field) {
            if (!$field->isValid()) {
                $valid = false;
            }
        }

        return $valid;
    }

    /**
     * Check if every field in the collection has been validated
     */
    public function isValidated(): bool
    {
        return $this->every(fn($field) => $field->isValidated());
    }

    /**
     * Set the field values from the given data
     *
     * If the `$default` argument is given, it will be used instead of missing data
     */
    public function setValues(mixed $data, mixed $default = null): static
    {
        $data = Arr::from($data);

        foreach ($this as $field) {
            if (Arr::has($data, $field->name())) {
                $field->set('value', Arr::get($data, $field->name()));
            } elseif (func_num_args() === 2) {
                $field->set('value', $default);
            }
        }

        return $this;
    }

    /**
     * Set the field values from a request
     */
    public function setValuesFromRequest(Request $request, mixed $default = null): static
    {
        return $this->setValues(Arr::extend(
            $request->query()->toArray(),
            $request->input()->toArray(),
            $request->files()->toArray(),
        ), $default);
    }
}
