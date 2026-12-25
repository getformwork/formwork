<?php

namespace Formwork\Fields\Types;

/**
 * @since 3.0.0
 */
class RangeField extends NumberField
{
    /**
     * Return whether the field should display ticks
     */
    public function ticks(): bool
    {
        return $this->is('ticks');
    }
}
