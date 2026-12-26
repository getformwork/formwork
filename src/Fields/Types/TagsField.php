<?php

namespace Formwork\Fields\Types;

use Formwork\Collections\Collection;
use Formwork\Utils\Arr;

/**
 * Handles a list of short text labels
 *
 * @since 3.0.0
 */
class TagsField extends ListField
{
    /**
     * Get the field dropdown options
     *
     * @return array<array-key, mixed>|null
     */
    public function options(): ?array
    {
        $options = $this->get('options');

        return $options !== null ? Arr::from($options) : null;
    }

    /**
     * Return whether the field accepts dropdown options
     */
    public function accept(): string
    {
        return $this->get('accept', 'options');
    }

    /**
     * @return Collection<string>
     */
    public function toValue(): Collection
    {
        return Collection::from($this->listValue());
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof Collection ? $value->toArray() : $value;
    }
}
