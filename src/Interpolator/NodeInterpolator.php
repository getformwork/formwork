<?php

namespace Formwork\Interpolator;

use Closure;
use Error;
use Formwork\Interpolator\Exceptions\InterpolationException;
use Formwork\Interpolator\Nodes\AbstractNode;
use Formwork\Interpolator\Nodes\ArrayKeysNode;
use Formwork\Interpolator\Nodes\ArrayNode;
use Formwork\Interpolator\Nodes\IdentifierNode;
use Formwork\Interpolator\Nodes\ImplicitArrayKeyNode;
use Formwork\Interpolator\Nodes\NumberNode;
use Formwork\Interpolator\Nodes\StringNode;

/**
 * Evaluates the nodes of an expression with the given variables
 */
class NodeInterpolator
{
    /**
     * Values which are always available, unless there are variables with the same name
     */
    protected const array CONSTANTS = ['true' => true, 'false' => false, 'null' => null];

    /**
     * @param array<string, mixed> $vars
     */
    public function __construct(
        protected readonly AbstractNode $node,
        protected readonly array $vars,
    ) {}

    /**
     * Return the value interpolated from the node
     *
     * @throws InterpolationException If the node cannot be interpolated
     */
    public function interpolate(): mixed
    {
        if ($this->node instanceof IdentifierNode) {
            return $this->interpolateIdentifierNode($this->node);
        }
        throw new InterpolationException(sprintf('Unexpected %s', $this->node));
    }

    /**
     * Interpolate a node
     */
    protected function interpolateNode(AbstractNode $node): mixed
    {
        if ($node instanceof IdentifierNode) {
            return $this->interpolateIdentifierNode($node);
        }

        if ($node instanceof ArrayNode) {
            return $this->interpolateArrayNode($node);
        }

        return $node->value();
    }

    /**
     * Interpolate an identifier node
     *
     * @param array<mixed>|object|null $parent
     */
    protected function interpolateIdentifierNode(IdentifierNode $identifierNode, array|object|null $parent = null): mixed
    {
        $name = $identifierNode->value();
        $arguments = $this->interpolateArguments($identifierNode);

        $value = match (true) {
            $parent === null  => $this->getVariable($name),
            is_array($parent) => $this->getArrayItem($parent, $name),
            default           => $this->getObjectMember($parent, $name, $arguments),
        };

        if ($value instanceof Closure && $arguments !== null) {
            $value = $value(...$arguments);
        }

        $traverse = $identifierNode->traverse();

        return $traverse === null ? $value : $this->traverse($value, $traverse);
    }

    /**
     * Interpolate the arguments of an identifier node
     *
     * @return list<mixed>|null Arguments, or `null` if the identifier is not called
     */
    protected function interpolateArguments(IdentifierNode $identifierNode): ?array
    {
        if ($identifierNode->arguments() === null) {
            return null;
        }

        $arguments = [];

        foreach ($identifierNode->arguments()->value() as $argument) {
            $arguments[] = $this->interpolateNode($argument);
        }

        return $arguments;
    }

    /**
     * Get the value of a variable or a constant
     *
     * @throws InterpolationException If the variable is undefined
     */
    protected function getVariable(string $name): mixed
    {
        $vars = $this->vars + self::CONSTANTS;

        if (!array_key_exists($name, $vars)) {
            throw new InterpolationException(sprintf('Undefined variable "%s"', $name));
        }

        return $vars[$name];
    }

    /**
     * Get the value of an array item
     *
     * @param array<mixed> $array
     *
     * @throws InterpolationException If the array has no such key
     */
    protected function getArrayItem(array $array, int|string $key): mixed
    {
        if (!array_key_exists($key, $array)) {
            throw new InterpolationException(sprintf('Undefined array key "%s"', $key));
        }

        return $array[$key];
    }

    /**
     * Get the value of a method, a property or a constant of an object
     *
     * @param list<mixed>|null $arguments Arguments, or `null` if the member is not called
     *
     * @throws InterpolationException If the member is undefined or not accessible
     */
    protected function getObjectMember(object $object, string $name, ?array $arguments): mixed
    {
        try {
            return match (true) {
                method_exists($object, $name)                                 => $object->{$name}(...$arguments ?? []),
                is_callable([$object, '__call'])                              => $object->__call($name, $arguments ?? []),
                $arguments === null && property_exists($object, $name)        => $object->{$name},
                $arguments === null && is_callable([$object, '__get'])        => $object->__get($name),
                $arguments === null && defined($object::class . '::' . $name) => $object::{$name},
                default                                                       => throw new InterpolationException(sprintf('Undefined class method, property or constant %s::%s', $object::class, $name)),
            };
        } catch (Error $e) {
            throw new InterpolationException(sprintf('Cannot access class method, property or constant %s::%s', $object::class, $name), $e->getCode(), previous: $e);
        }
    }

    /**
     * Get the value reached from another one with the given node
     *
     * @throws InterpolationException If the value is not an array or an object, or if the node is not valid
     */
    protected function traverse(mixed $value, AbstractNode $node): mixed
    {
        if ($value === null) {
            throw new InterpolationException('Cannot traverse null value');
        }

        if (is_scalar($value)) {
            throw new InterpolationException(sprintf('Scalar value "%s" cannot be traversed like arrays or objects', $value));
        }

        if (is_resource($value)) {
            throw new InterpolationException('Resources cannot be traversed like arrays or objects');
        }

        if ($node instanceof IdentifierNode) {
            return $this->interpolateIdentifierNode($node, $value);
        }

        if ($node instanceof NumberNode || $node instanceof StringNode) {
            return $this->getArrayItem(is_array($value) ? $value : [], $this->validateArrayKey($node->value()));
        }

        throw new InterpolationException(sprintf(
            'Invalid %s',
            is_object($value) ? 'class method, property or constant name' : 'array key',
        ));
    }

    /**
     * Interpolate an array node
     *
     * @return array<mixed>
     */
    protected function interpolateArrayNode(ArrayNode $arrayNode): array
    {
        $result = [];
        $keys = $this->interpolateArrayKeysNode($arrayNode->keys());

        foreach ($arrayNode->value() as $i => $value) {
            $key = $keys[$i];
            $result[$key] = $this->interpolateNode($value);
        }

        return $result;
    }

    /**
     * Interpolate an array keys node
     *
     * @throws InterpolationException If the type of a key is not valid
     *
     * @return list<array-key>
     */
    protected function interpolateArrayKeysNode(ArrayKeysNode $arrayKeysNode): array
    {
        $offset = -1;

        $result = [];

        foreach ($arrayKeysNode->value() as $key) {
            switch ($key->type()) {
                case ImplicitArrayKeyNode::TYPE:
                    $offset++;
                    $result[] = $offset;
                    continue 2; // break out of the switch and continue the foreach loop

                case NumberNode::TYPE:
                case StringNode::TYPE:
                    $value = $key->value();
                    break;

                case IdentifierNode::TYPE:
                    $value = $this->interpolateIdentifierNode($key);
                    break;

                default:
                    throw new InterpolationException(sprintf('Invalid array key type "%s"', $key->type()));
            }

            $value = $this->validateArrayKey($value);

            if (is_int($value)) {
                $offset = $value;
            }

            $result[] = $value;
        }

        return $result;
    }

    /**
     * Validate an array key
     *
     * @throws InterpolationException If the key is not scalar
     *
     * @see https://www.php.net/manual/en/language.types.array.php
     */
    protected function validateArrayKey(mixed $key): int|string
    {
        switch (true) {
            case is_bool($key):
            case is_float($key):
            case is_string($key) && ctype_digit($key) && $key[0] !== '0':
                return (int) $key;

            case is_int($key):
            case is_string($key):
                return $key;

            case $key === null:
                return '';

            default:
                throw new InterpolationException('Invalid non-scalar array key');
        }
    }
}
