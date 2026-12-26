<?php

namespace Formwork\Fields\Layout;

use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataGetter;
use Formwork\Fields\Translations\Translations;

/**
 * Represents a tab containing the sections of a layout
 *
 * @since 2.3.0
 */
class Tab implements Arrayable
{
    use DataGetter;
    use DataArrayable;
    use Translations;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        array $data,
    ) {
        $this->data = ['order' => PHP_INT_MAX, ...$data];
    }

    /**
     * Get the tab name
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
     * Get the tab label
     */
    public function label(): ?string
    {
        return $this->translate($this->get('label', $this->name()));
    }

    /**
     * Get the tab order
     */
    public function order(): int
    {
        return $this->get('order');
    }
}
