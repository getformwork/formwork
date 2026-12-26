<?php

namespace Formwork\Interpolator\Nodes;

/**
 * Node for an array key which is not specified
 */
class ImplicitArrayKeyNode extends AbstractNode
{
    public const string TYPE = 'implicit array key';

    public function __construct()
    {
        $this->value = null;
    }
}
