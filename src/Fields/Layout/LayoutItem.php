<?php

namespace Formwork\Fields\Layout;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataGetter;
use Formwork\Translations\Translations;

/**
 * Base class of the elements of a layout, which have a name, a label and an order
 *
 * @since 3.0.0
 */
abstract class LayoutItem implements Arrayable
{
    use DataGetter;
    use DataArrayable;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        array $data,
        protected Translations $translations,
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
