<?php

namespace Formwork\Fields;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Content\Model;
use Formwork\Fields\Layout\Layout;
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
    protected ?Layout $layout = null;

    /**
     * Fields model
     */
    protected ?Model $model = null;

    /**
     * Create a collection of the fields of a model which are loaded only when they are accessed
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
     * Get the fields layout, or `null` if there is none
     */
    public function layout(): ?Layout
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
     * The fields missing from the data keep their value
     */
    public function setValues(mixed $data): static
    {
        $data = Arr::from($data);

        foreach ($this as $field) {
            if (Arr::has($data, $field->name())) {
                $field->set('value', Arr::get($data, $field->name()));
            }
        }

        return $this;
    }
}
