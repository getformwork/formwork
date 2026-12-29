<?php

namespace Formwork\Router;

use Closure;
use InvalidArgumentException;

/**
 * Defines a route with its path, methods, constraints and action
 */
class Route
{
    /**
     * Default route methods
     *
     * @var list<value-of<Router::REQUEST_METHODS>>
     */
    protected const array DEFAULT_METHODS = ['GET'];

    /**
     * Default route types
     *
     * @var list<value-of<Router::REQUEST_TYPES>>
     */
    protected const array DEFAULT_TYPES = ['HTTP'];

    /**
     * Route action
     *
     * @var callable|string
     */
    protected $action;

    /**
     * Route action parameters
     *
     * @var array<string, mixed>
     */
    protected $actionParameters = [];

    /**
     * Route methods
     *
     * @var list<string>
     */
    protected array $methods = self::DEFAULT_METHODS;

    /**
     * Route types
     *
     * @var list<string>
     */
    protected array $types = self::DEFAULT_TYPES;

    /**
     * Route parameter constraints
     *
     * @var array<string, array<mixed>|Closure>
     */
    protected array $constraints = [];

    /**
     * Route prefix
     */
    protected string $prefix = '';

    public function __construct(
        protected readonly string $name,
        protected readonly string $path,
    ) {}

    /**
     * Get the route name
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Get the route path
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Set the route action
     *
     * @param callable|string $action
     */
    public function action($action): self
    {
        $this->action = $action;
        return $this;
    }

    /**
     * Set the route action parameters
     *
     * @param array<string, mixed> $parameters
     *
     * @since 2.3.0
     */
    public function actionParameters(array $parameters): self
    {
        $this->actionParameters = $parameters;
        return $this;
    }

    /**
     * Get the route action
     *
     * @return callable|string
     */
    public function getAction()
    {
        return $this->action;
    }

    /**
     * Get the route action parameters
     *
     * @return array<string, mixed>
     *
     * @since 2.3.0
     */
    public function getActionParameters(): array
    {
        return $this->actionParameters;
    }

    /**
     * Set the route methods
     */
    public function methods(string ...$methods): self
    {
        if (!array_is_list($methods)) {
            throw new InvalidArgumentException(sprintf('%s() accepts only unnamed arguments', __METHOD__));
        }
        $this->methods = $methods;
        return $this;
    }

    /**
     * Get the route methods
     *
     * @return list<string>
     */
    public function getMethods(): array
    {
        return $this->methods;
    }

    /**
     * Set the route types
     */
    public function types(string ...$types): self
    {
        if (!array_is_list($types)) {
            throw new InvalidArgumentException(sprintf('%s() accepts only unnamed arguments', __METHOD__));
        }
        $this->types = $types;
        return $this;
    }

    /**
     * Get the route types
     *
     * @return list<string>
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    /**
     * Set the route prefix
     */
    public function prefix(string $prefix): self
    {
        $this->prefix = $prefix;
        return $this;
    }

    /**
     * Get the route prefix
     */
    public function getPrefix(): string
    {
        return $this->prefix;
    }

    /**
     * Set the constraint of a route parameter
     *
     * @since 2.2.0
     *
     * @param array<mixed>|Closure $constraint
     */
    public function where(string $parameter, Closure|array $constraint): self
    {
        $this->constraints[$parameter] = $constraint;
        return $this;
    }

    /**
     * Get the route parameter constraints
     *
     * @since 2.2.0
     *
     * @return array<string, array<mixed>|Closure>
     */
    public function getConstraints(): array
    {
        return $this->constraints;
    }
}
