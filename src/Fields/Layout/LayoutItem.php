<?php

namespace Formwork\Fields\Layout;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataGetter;
use Formwork\Translations\Translations;

/**
 * Describes a section or a tab of a layout, with its name, label and order
 *
 * @since 3.0.0
 */
class LayoutItem implements Arrayable
{
    use DataGetter;
    use DataArrayable;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        array $data,
        protected readonly Translations $translations,
    ) {
        $this->data = ['order' => PHP_INT_MAX, ...$data];
    }

    /**
     * Get the item name
     */
    public function name(): ?string
    {
        return $this->get('name');
    }

    /**
     * Check if the value of a key is equal to boolean `true`
     *
     * @param bool $default Value used if the key is not present
     */
    public function is(string $key, bool $default = false): bool
    {
        return $this->get($key, $default) === true;
    }

    /**
     * Get the item label
     */
    public function label(): ?string
    {
        $label = $this->get('label', $this->name());

        return $label !== null ? $this->translations->getCurrent()->interpolate($label) : null;
    }

    /**
     * Get the item order
     */
    public function order(): int
    {
        return $this->get('order');
    }
}
