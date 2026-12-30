<?php

namespace Formwork\Collections;

use Closure;
use ReflectionClass;

/**
 * Lets a collection load its items when they are used for the first time
 *
 * @template T
 *
 * @since 3.0.0
 */
trait LazyItems
{
    /**
     * @param array<int|string, T> $data
     */
    abstract public function __construct(array $data = []);

    /**
     * Create a collection whose items are loaded when they are used for the first time
     *
     * Only the items are lazy: the other properties of the collection can be read and set without loading them
     *
     * @param Closure(static): array<int|string, T> $loader Function returning the items, which receives the collection
     */
    public static function createLazy(Closure $loader): static
    {
        $reflectionClass = new ReflectionClass(static::class);

        $collection = $reflectionClass->newLazyGhost(static fn(self $collection) => $collection->__construct($loader($collection)));

        foreach ($reflectionClass->getProperties() as $property) {
            if (!$property->isStatic() && $property->name !== 'data') {
                $property->skipLazyInitialization($collection);
            }
        }

        return $collection;
    }

    /**
     * Check if the items are loaded, which is always true unless the collection is lazy
     */
    protected function isLoaded(): bool
    {
        return !new ReflectionClass($this)->isUninitializedLazyObject($this);
    }
}
