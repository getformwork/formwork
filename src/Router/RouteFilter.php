<?php

namespace Formwork\Router;

use InvalidArgumentException;

/**
 * Defines an action to run before the one of the matching routes
 */
class RouteFilter
{
    /**
     * Default filter methods
     *
     * @var list<value-of<Router::REQUEST_METHODS>>
     */
    protected const array DEFAULT_METHODS = ['GET'];

    /**
     * Default filter types
     *
     * @var list<value-of<Router::REQUEST_TYPES>>
     */
    protected const array DEFAULT_TYPES = ['HTTP'];

    /**
     * Filter action
     *
     * @var callable|string
     */
    protected $action;

    /**
     * Filter methods
     *
     * @var list<string>
     */
    protected array $methods = self::DEFAULT_METHODS;

    /**
     * Filter types
     *
     * @var list<string>
     */
    protected array $types = self::DEFAULT_TYPES;

    /**
     * Filter prefix
     */
    protected string $prefix = '';

    /**
     * Prefixes of the requests to which the filter does not apply
     *
     * @var list<string>
     */
    protected array $exceptions = [];

    /**
     * @param callable|string $action
     */
    public function __construct(
        protected string $name,
        $action,
    ) {
        $this->action = $action;
    }

    /**
     * Get the filter name
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Get the filter action
     *
     * @return callable|string
     */
    public function getAction()
    {
        return $this->action;
    }

    /**
     * Set the filter methods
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
     * Get the filter methods
     *
     * @return list<string>
     */
    public function getMethods(): array
    {
        return $this->methods;
    }

    /**
     * Set the filter types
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
     * Get the filter types
     *
     * @return list<string>
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    /**
     * Set the filter prefix
     */
    public function prefix(string $prefix): self
    {
        $this->prefix = $prefix;
        return $this;
    }

    /**
     * Get the filter prefix
     */
    public function getPrefix(): string
    {
        return $this->prefix;
    }

    /**
     * Do not apply the filter to the requests with the given prefix, e.g. because they have their own checks
     *
     * @since 3.0.0
     */
    public function except(string $prefix): self
    {
        $this->exceptions[] = $prefix;
        return $this;
    }

    /**
     * Get the prefixes of the requests to which the filter does not apply
     *
     * @return list<string>
     *
     * @since 3.0.0
     */
    public function getExceptions(): array
    {
        return $this->exceptions;
    }
}
