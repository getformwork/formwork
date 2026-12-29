<?php

namespace Formwork\Interpolator\Nodes;

/**
 * Represents a name, such as a variable, a property or a method
 */
class IdentifierNode extends AbstractNode
{
    public const string TYPE = 'identifier';

    public function __construct(
        string $value,
        protected readonly ?ArgumentsNode $argumentsNode,
        protected readonly ?AbstractNode $node,
    ) {
        $this->value = $value;
    }

    /**
     * Get the node arguments
     */
    public function arguments(): ?ArgumentsNode
    {
        return $this->argumentsNode;
    }

    /**
     * Get the node used to traverse
     */
    public function traverse(): ?AbstractNode
    {
        return $this->node;
    }
}
