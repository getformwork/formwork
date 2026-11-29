<?php

namespace Formwork\Services;

use Closure;
use Formwork\Services\Attributes\Service;
use Formwork\Services\Exceptions\ContainerException;
use Formwork\Services\Exceptions\ServiceNotFoundException;
use Formwork\Services\Exceptions\ServiceResolutionException;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionNamedType;
use Throwable;

class Container implements ContainerInterface
{
    /**
     * Defined services
     *
     * @var array<string, ServiceDefinition>
     */
    protected array $defined = [];

    /**
     * Resolved services
     *
     * @var array<string, object>
     */
    protected array $resolved = [];

    /**
     * Service aliases
     *
     * @var array<string, string>
     */
    protected array $aliases = [];

    /**
     * Stack of services being resolved
     *
     * @var list<string>
     */
    private array $resolveStack = [];

    /**
     * Define a new service
     *
     * @throws ContainerException If the service is already resolved
     */
    public function define(string $name, ?object $object = null): ServiceDefinition
    {
        if (isset($this->resolved[$name])) {
            throw new ContainerException(sprintf('Cannot redefine service "%s": already resolved', $name));
        }

        // A new definition takes precedence over an alias with the same name
        unset($this->aliases[$name]);

        return $this->defined[$name] = new ServiceDefinition($name, $object, $this);
    }

    /**
     * Build a new instance of a class, resolving its dependencies and passing static parameters
     *
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $parameters
     *
     * @throws ContainerException If the class does not exist or cannot be instantiated
     *
     * @return T
     */
    public function build(string $class, array $parameters = []): object
    {
        if (!class_exists($class)) {
            throw new ContainerException(sprintf('Cannot instantiate "%s": class does not exist', $class));
        }

        $reflectionClass = new ReflectionClass($class);

        if (!$reflectionClass->isInstantiable()) {
            throw new ContainerException(sprintf('Cannot instantiate "%s": class is not instantiable', $class));
        }

        $constructor = $reflectionClass->getConstructor();

        if ($constructor === null) {
            return new $class();
        }

        $arguments = $this->buildArguments($constructor, $parameters);

        return new $class(...$arguments);
    }

    /**
     * Call a closure, resolving its dependencies and passing static parameters
     *
     * @param array<string, mixed> $parameters
     */
    public function call(Closure $closure, array $parameters = []): mixed
    {
        $arguments = $this->buildArguments(new ReflectionFunction($closure), $parameters);

        return $closure(...$arguments);
    }

    /**
     * Alias a service to another service
     *
     * @throws ContainerException If the alias name is already defined
     * @throws ContainerException If a circular alias is detected
     */
    public function alias(string $alias, string $target): void
    {
        if (isset($this->defined[$alias])) {
            throw new ContainerException(sprintf('Cannot use "%s" as an alias: name already defined', $alias));
        }

        $visited = [$alias => true];
        $current = $target;

        while (true) {
            if (isset($visited[$current])) {
                throw new ContainerException(sprintf('Circular service alias detected: "%s"', implode('" -> "', [...array_keys($visited), $current])));
            }

            $visited[$current] = true;

            if (!isset($this->aliases[$current])) {
                break;
            }

            $current = $this->aliases[$current];
        }

        $this->aliases[$alias] = $target;
    }

    /**
     * Get a service instance, resolving it if needed
     *
     * @template T of object
     *
     * @param class-string<T>|string $name
     *
     * @return ($name is class-string<T> ? T : object)
     */
    public function get(string $name): object
    {
        $name = $this->resolveAlias($name);

        if (!$this->has($name)) {
            throw new ServiceNotFoundException(sprintf('Instance of "%s" not found', $name));
        }

        return $this->resolved[$name] ??= $this->resolve($name);
    }

    /**
     * Return whether a service is defined
     */
    public function has(string $name): bool
    {
        return isset($this->defined[$this->resolveAlias($name)]);
    }

    /**
     * Return whether a service is resolved
     */
    public function isResolved(string $name): bool
    {
        return isset($this->resolved[$this->resolveAlias($name)]);
    }

    /**
     * Resolve a service
     */
    public function resolve(string $name): object
    {
        $name = $this->resolveAlias($name);

        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        /**
         * @var class-string $name
         */

        if (in_array($name, $this->resolveStack, true)) {
            throw new ServiceResolutionException(sprintf('Already resolving "%s". Resolution stack: "%s"', $name, implode('", "', $this->resolveStack)));
        }

        $this->resolveStack[] = $name;

        try {
            if (!$this->has($name)) {
                throw new ServiceResolutionException(sprintf('Trying to resolve undefined service "%s"', $name));
            }

            $definition = $this->defined[$name];

            $parameters = $definition->getParameters();

            array_walk_recursive($parameters, function (&$parameter) {
                if ($parameter instanceof Closure) {
                    $parameter = $this->call($parameter);
                }
            });

            $object = $definition->getObject();

            $loader = $definition->getLoader();

            if ($loader !== null) {
                if ($object !== null) {
                    throw new ServiceResolutionException('Instantiated object cannot have loaders');
                }

                if (!is_subclass_of($loader, ServiceLoaderInterface::class)) {
                    throw new ServiceResolutionException('Invalid loader');
                }

                /**
                 * @var ServiceLoaderInterface
                 */
                $loaderInstance = $this->build($loader, $parameters);

                $service = $loaderInstance->load($this);
            } elseif ($object === null) {
                $service = $this->build($name, $parameters);
            } elseif ($object instanceof Closure) {
                $service = $this->call($object, $parameters);
            } else {
                $service = $object;
            }

            if (!is_object($service)) {
                throw new ServiceResolutionException(sprintf('Service "%s" must resolve to an object, %s given', $name, get_debug_type($service)));
            }

            $this->resolved[$name] = $service;
        } finally {
            array_pop($this->resolveStack);
        }

        try {
            if (isset($loaderInstance) && $loaderInstance instanceof ResolutionAwareServiceLoaderInterface) {
                $loaderInstance->onResolved($service, $this);
            }
        } catch (Throwable $throwable) {
            unset($this->resolved[$name]);
            throw $throwable;
        }

        return $service;
    }

    /**
     * Resolve all eager (non-lazy) services in the container
     *
     * @since 2.4.0
     *
     * @internal
     */
    public function resolveEagerServices(): void
    {
        // Resolving a service may define new eager services, so repeat until none are left
        do {
            $resolved = false;
            foreach ($this->defined as $name => $definition) {
                if (!$definition->isLazy() && !$this->isResolved($name)) {
                    $this->resolve($name);
                    $resolved = true;
                }
            }
        } while ($resolved);
    }

    /**
     * Build arguments for a function or method
     *
     * @param array<string, mixed> $parameters
     *
     * @return list<mixed>
     */
    private function buildArguments(ReflectionFunctionAbstract $reflectionFunctionAbstract, array $parameters = []): array
    {
        $arguments = [];

        foreach ($reflectionFunctionAbstract->getParameters() as $reflectionParameter) {
            $type = $reflectionParameter->getType();
            $name = $reflectionParameter->getName();

            if (array_key_exists($name, $parameters)) {
                if ($reflectionParameter->isVariadic()) {
                    if (!is_array($parameters[$name])) {
                        throw new ContainerException(sprintf('The parameter value for the variadic argument $%s must be an array', $name));
                    }
                    $arguments = [...$arguments, ...array_values($parameters[$name])];
                    continue;
                }

                $arguments[] = $parameters[$name];
                continue;
            }

            $serviceAttributeName = null;

            // Resolve specific service if defined with the #[Service] attribute
            if (($serviceAttributes = $reflectionParameter->getAttributes(Service::class)) !== []) {
                if (count($serviceAttributes) > 1) {
                    throw new ContainerException(sprintf('Multiple #[Service] attributes found for argument $%s', $name));
                }

                $serviceAttributeName = $serviceAttributes[0]->newInstance()->name;

                if ($this->has($serviceAttributeName)) {
                    $arguments[] = $this->get($serviceAttributeName);
                    continue;
                }
            }

            // Resolve class/interface if defined in the container
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin() && $this->has($type->getName())) {
                $arguments[] = $this->get($type->getName());
                continue;
            }

            if ($reflectionParameter->isDefaultValueAvailable()) {
                $arguments[] = $reflectionParameter->getDefaultValue();
                continue;
            }

            // Skip optional parameters without default value (e.g., variadic parameters)
            if ($reflectionParameter->isOptional()) {
                continue;
            }

            // Report the missing service name if specified with the #[Service] attribute
            if ($serviceAttributeName !== null) {
                throw new ServiceNotFoundException(sprintf('Cannot instantiate argument $%s: no container definition satisfies the service "%s" and no default value is available', $name, $serviceAttributeName));
            }

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                throw new ServiceNotFoundException(sprintf('Cannot instantiate argument $%s: no container definition satisfies the parameter type "%s" and no default value is available', $name, $type->getName()));
            }

            throw new ContainerException(sprintf('Cannot instantiate argument $%s: no default value is available', $name));
        }

        return $arguments;
    }

    /**
     * Resolve an alias
     */
    private function resolveAlias(string $name): string
    {
        $visited = [];

        while (isset($this->aliases[$name])) {
            if (isset($visited[$name])) {
                throw new ContainerException(sprintf('Circular service alias detected: "%s"', implode('" -> "', [...array_keys($visited), $name])));
            }

            $visited[$name] = true;
            $name = $this->aliases[$name];
        }

        return $name;
    }
}
