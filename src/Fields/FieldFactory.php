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
        private Container $container,
        private FieldTypes $fieldTypes,
        private Translations $translations,
    ) {}

    /**
     * Create a new Field instance
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the field has no type or its type does not exist
     */
    public function make(string $name, array $data = [], ?FieldCollection $parentFieldCollection = null): Field
    {
        $class = $this->fieldTypes->get($this->typeOf($name, $data));

        // Most of the fields do not require services, so avoid resolving the arguments
        $field = $this->requiresServices($class)
            ? $this->container->build($class, ['name' => $name, 'data' => $data, 'parentFieldCollection' => $parentFieldCollection])
            : new $class($name, $data, $parentFieldCollection);

        $field->setTranslations($this->translations);

        return $field;
    }

    /**
     * Return whether the type of a field, and the one of its items if any, exists
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the field has no type
     *
     * @since 3.0.0
     */
    public function supports(string $name, array $data): bool
    {
        return $this->fieldTypes->has($this->typeOf($name, $data))
            && (!isset($data['items']['type']) || $this->fieldTypes->has($data['items']['type']));
    }

    /**
     * Return the type of a field from its data
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException If the field has no type
     */
    private function typeOf(string $name, array $data): string
    {
        return $data['type'] ?? throw new InvalidArgumentException(sprintf('Field "%s" must have a type', $name));
    }

    /**
     * Return whether the constructor of a field class has more parameters than `Field`
     *
     * @param class-string<Field> $class
     */
    private function requiresServices(string $class): bool
    {
        return $this->requireServices[$class] ??= new ReflectionMethod($class, '__construct')->class !== Field::class;
    }
}
