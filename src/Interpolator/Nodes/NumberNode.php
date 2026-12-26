<?php

namespace Formwork\Interpolator\Nodes;

/**
 * Represents a number
 */
class NumberNode extends AbstractNode
{
    public const string TYPE = 'number';

    public function __construct(float|int $value)
    {
        $this->value = $value;
    }
}
