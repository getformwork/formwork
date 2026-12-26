<?php

namespace Formwork\Interpolator\Nodes;

/**
 * Node for the arguments of a call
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
