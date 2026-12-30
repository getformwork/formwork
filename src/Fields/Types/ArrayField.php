<?php

namespace Formwork\Fields\Types;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\Str;

/**
 * Handles a list of values or key-value pairs
 *
 * @since 3.0.0
 */
class ArrayField extends Field
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentCollection,
        protected readonly FieldFactory $fieldFactory,
    ) {
        parent::__construct($name, $data, $parentCollection);
    }

    /**
     * Check if the field is associative
     */
    public function isAssociative(): bool
    {
        return $this->is('associative');
    }

    /**
     * Check if the field allows empty values
     */
    public function allowEmptyValues(): bool
    {
        return $this->is('allowEmptyValues');
    }

    /**
     * Return the fields for each item in the array
     *
     * @param array<array-key, mixed> $default
     */
    public function items(array $default = []): FieldCollection
    {
        $value = $this->value();

        $fieldCollection = $this->createItems(is_array($value) && $value !== [] ? $value : $default);
        $fieldCollection->isValid();

        return $fieldCollection;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function toValue(): array
    {
        $value = $this->value();

        if (!is_array($value)) {
            return [];
        }

        $values = [];

        foreach ($this->createItems($value) as $field) {
            $item = $field->value();
            // Items can be nested arrays if their type is not given
            $values[$field->get('itemKey')] = is_array($item) && !$this->has('items') ? $item : $field->toValue();
        }

        return $values;
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function validateValue(mixed $value): array
    {
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        if (Constraint::isEmpty($value)) {
            return [];
        }

        if (!is_array($value)) {
            throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s"', $this->name(), $this->type()));
        }

        $value = $this->rejectEmptyItems($value);

        // Items can have any value, including nested arrays, if their type is not given
        if (!$this->has('items')) {
            return $value;
        }

        foreach ($this->createItems($value) as $field) {
            $value[$field->get('itemKey')] = $field->validate()->value();
        }

        // Items can be empty after being validated
        return $this->rejectEmptyItems($value);
    }

    /**
     * Remove the empty items from an array, unless they are allowed
     *
     * @param array<array-key, mixed> $items
     *
     * @return array<array-key, mixed>
     */
    protected function rejectEmptyItems(array $items): array
    {
        if ($this->isAssociative() && $this->allowEmptyValues()) {
            return $items;
        }

        $values = Arr::reject($items, static fn($item): bool => Constraint::isEmpty($item));

        // Lists are still lists without their empty items
        return !$this->isAssociative() && array_is_list($items) ? array_values($values) : $values;
    }

    /**
     * Create the fields for the given items
     *
     * @param array<array-key, mixed> $items
     */
    protected function createItems(array $items): FieldCollection
    {
        $fieldCollection = new FieldCollection();
        $fieldCollection->setModel($this->parentCollection()?->model());

        foreach ($items as $key => $value) {
            $baseName = $fieldName = Str::slug("{$this->name()}-{$key}");

            // Different keys can have the same slug
            for ($i = 2; $fieldCollection->has($fieldName); $i++) {
                $fieldName = "{$baseName}-{$i}";
            }

            $formKey = $this->isAssociative() ? $key : '';

            $field = $this->fieldFactory->make($fieldName, [
                ...$this->get('items', ['type' => 'text']),
                'formName'    => "{$this->formName()}[{$formKey}]",
                'itemKey'     => $key,
                'placeholder' => $this->get('placeholderValue'),
                'value'       => $value,
            ], $fieldCollection);

            $fieldCollection->set($fieldName, $field);
        }

        return $fieldCollection;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default' => [],
        ];
    }
}
