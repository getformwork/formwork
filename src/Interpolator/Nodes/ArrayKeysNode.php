<?php

namespace Formwork\Interpolator\Nodes;

/**
 * Node for the keys of an array
 */
class ArrayKeysNode extends AbstractNode
{
    public const string TYPE = 'array keys';

    /**
     * @param list<AbstractNode> $value
     */
    public function __construct(array $value)
    {
        $this->value = $value;
    }
}
