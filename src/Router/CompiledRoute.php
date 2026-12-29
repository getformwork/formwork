<?php

namespace Formwork\Router;

/**
 * Holds the regular expression and the parameters of a route
 */
class CompiledRoute
{
    /**
     * @param list<string> $params
     */
    public function __construct(
        protected readonly string $path,
        protected readonly string $regex,
        protected readonly array $params,
    ) {}

    /**
     * Get the route path
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Get the compiled route regex
     */
    public function regex(): string
    {
        return $this->regex;
    }

    /**
     * Get the route params
     *
     * @return list<string>
     */
    public function params(): array
    {
        return $this->params;
    }
}
