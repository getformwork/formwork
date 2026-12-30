<?php

namespace Formwork\Fields;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Collections\LazyItems;
use Formwork\Content\Model;
use Formwork\Fields\Layout\Layout;
use Formwork\Utils\Arr;

/**
 * Groups the fields of a model, scheme or form and sets their values
 *
 * @extends AbstractCollection<Field>
 */
#[Collection(dataType: Field::class, associative: true, mutable: true)]
class FieldCollection extends AbstractCollection
{
    /** @use LazyItems<Field> */
    use LazyItems;

    /**
     * Fields layout
     */
    protected ?Layout $layout = null;

    /**
     * Fields model
     */
    protected ?Model $model = null;

    /**
     * Data given before the fields are loaded, if the collection is lazy
     *
     * @var list<array<array-key, mixed>>
     */
    protected array $pendingData = [];

    /**
     * @param array<int|string, Field> $data
     */
    public function __construct(array $data = [])
    {
        parent::__construct($data);

        foreach ($this->pendingData as $values) {
            $this->setValues($values);
        }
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
     * The fields missing from the data keep their value. If the collection is lazy, the values are set when it is loaded
     */
    public function setValues(mixed $data): static
    {
        $data = Arr::from($data);

        if (!$this->isLoaded()) {
            $this->pendingData[] = $data;
            return $this;
        }

        foreach ($this as $field) {
            if (Arr::has($data, $field->name())) {
                $field->set('value', Arr::get($data, $field->name()));
            }
        }

        return $this;
    }
}
