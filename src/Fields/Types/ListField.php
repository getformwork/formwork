<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Utils\Constraint;

/**
 * Base class for the fields whose value is a list of strings
 *
 * @since 3.0.0
 */
abstract class ListField extends Field
{
    public function __toString(): string
    {
        return implode(', ', $this->value() ?? []);
    }

    /**
     * Return the maximum number of items allowed in the field
     */
    public function limit(): ?int
    {
        return $this->get('limit');
    }

    /**
     * Return whether the field items are orderable
     */
    public function isOrderable(): bool
    {
        return $this->is('orderable', true);
    }

    /**
     * @return list<string>
     */
    protected function validateValue(mixed $value): array
    {
        if (Constraint::isEmpty($value)) {
            return [];
        }

        if (is_string($value)) {
            $value = array_map(trim(...), explode(',', $value));
        }

        // Items can only be strings or numbers, not nested arrays or other values
        if (!is_array($value) || !array_all($value, static fn($item): bool => is_string($item) || is_int($item) || is_float($item))) {
            throw $this->invalidValue();
        }

        $value = array_map(static fn(int|float|string $item): string => (string) $item, $value);

        if ($this->has('pattern')) {
            $value = array_filter($value, fn(string $item): bool => Constraint::matchesRegex($item, $this->get('pattern')));
        }

        if ($this->limit() !== null && count($value) > $this->limit()) {
            throw new ValidationException(sprintf('Field "%s" of type "%s" has a limit of %d items', $this->name(), $this->type(), $this->limit()), 'tooManyItems', ['limit' => $this->limit()]);
        }

        return array_values(array_filter($value));
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default'   => [],
            'translate' => ['label', 'description', 'suggestion', 'placeholder'],
        ];
    }
}
