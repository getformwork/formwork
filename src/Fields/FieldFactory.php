<?php

namespace Formwork\Fields;

use Formwork\Services\Container;
use Formwork\Translations\Translations;
use InvalidArgumentException;
use ReflectionMethod;

/**
 * Creates fields from their type and data
 */
final class FieldFactory
{
    /**
     * Whether the constructors of the field classes require services
     *
     * @var array<class-string<Field>, bool>
     */
    private array $requireServices = [];

    public function __construct(
        private readonly Container $container,
        private readonly FieldTypes $fieldTypes,
        private readonly Translations $translations,
    ) {}

    /**
     * Create a new Field instance
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the field has no type or its type does not exist
     */
    public function make(string $name, array $data = [], ?FieldCollection $parentCollection = null): Field
    {
        $type = $data['type'] ?? throw new InvalidArgumentException(sprintf('Field "%s" must have a type', $name));
        $class = $this->fieldTypes->get($type);

        // Most of the fields do not require services, so avoid resolving the arguments
        $field = $this->requiresServices($class)
            ? $this->container->build($class, ['name' => $name, 'data' => $data, 'parentCollection' => $parentCollection])
            : new $class($name, $data, $parentCollection);

        $field->setTranslations($this->translations);

        return $field;
    }

    /**
     * Check if the constructor of a field class has more parameters than `Field`
     *
     * @param class-string<Field> $class
     */
    private function requiresServices(string $class): bool
    {
        return $this->requireServices[$class] ??= new ReflectionMethod($class, '__construct')->class !== Field::class;
    }
}
