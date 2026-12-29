<?php

namespace Formwork\Interpolator\Nodes;

/**
 * Represents the arguments of a method call
 */
class ArgumentsNode extends AbstractNode
{
    public const string TYPE = 'arguments';

    /**
     * @param list<AbstractNode> $value
     */
    public function __construct(array $value)
    {
        $this->value = $value;
    }
}
