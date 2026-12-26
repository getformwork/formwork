<?php

namespace Formwork\Services;

use Closure;
use Formwork\Utils\Arr;

/**
 * Defines how a service is created, with its parameters and aliases
 */
class ServiceDefinition
{
    /**
     * Service parameters
     *
     * @var array<string, mixed>
     */
    protected array $parameters = [];

    /**
     * Callbacks to run after the service is resolved
     *
     * @var list<Closure>
     */
    protected array $resolvedCallbacks = [];

    public function __construct(
        protected string $name,
        protected ?object $object,
        protected Container $container,
    ) {}

    /**
     * Get the service name
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Get the service object
     */
    public function getObject(): ?object
    {
        return $this->object;
    }

    /**
     * Set a parameter for the service
     */
    public function parameter(string $name, mixed $value): self
    {
        Arr::set($this->parameters, $name, $value);
        return $this;
    }

    /**
     * Get the service parameters
     *
     * @return array<string, mixed>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Run a callback after the service is resolved, to complete it
     *
     * The arguments of the callback are resolved from the container. The callback is dropped if the service is defined again
     *
     * @since 3.0.0
     */
    public function onResolved(Closure $callback): self
    {
        $this->resolvedCallbacks[] = $callback;
        return $this;
    }

    /**
     * Get the callbacks to run after the service is resolved
     *
     * @since 3.0.0
     *
     * @return list<Closure>
     */
    public function getResolvedCallbacks(): array
    {
        return $this->resolvedCallbacks;
    }

    /**
     * Set the service alias
     */
    public function alias(string $alias): self
    {
        $this->container->alias($alias, $this->name);
        return $this;
    }
}
