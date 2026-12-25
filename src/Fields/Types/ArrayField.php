<?php

namespace Formwork\Fields\Types;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\Str;

/**
 * @since 3.0.0
 */
class ArrayField extends Field
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        protected FieldFactory $fieldFactory,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
    }

    /**
     * Return whether the field is associative
     */
    public function isAssociative(): bool
    {
        return $this->is('associative');
    }

    /**
     * Return whether the field allows empty values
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
        $fieldCollection = new FieldCollection();
        $fieldCollection->setModel($this->parent()?->model());

        foreach ($this->value() ?: $default as $key => $value) {
            $fieldName = Str::slug("{$this->name()}-{$key}");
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

        return $fieldCollection->validate();
    }

    /**
     * @return array<array-key, Field>
     */
    public function return(): array
    {
        return $this->items()->keyBy('itemKey')->toArray();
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
            throw $this->invalidValue();
        }

        if (!$this->isAssociative() || !$this->allowEmptyValues()) {
            return Arr::reject($value, static fn($item): bool => Constraint::isEmpty($item));
        }

        return $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default'   => [],
            'translate' => ['label', 'description', 'suggestion', 'placeholderKey', 'placeholderValue'],
        ];
    }
}
