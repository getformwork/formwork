<?php

namespace Formwork\Fields\Dynamic;

use Closure;
use Formwork\Services\Container;

/**
 * Variables available to the expressions of dynamic field values
 */
class DynamicFieldVars
{
    /**
     * Variables returned by the loaders already called
     *
     * @var array<string, mixed>
     */
    protected array $vars = [];

    /**
     * @param array<int, Closure> $loaders
     */
    public function __construct(
        protected Container $container,
        protected array $loaders = [],
    ) {}

    /**
     * Add the variables returned by a closure
     *
     * The closure is called once, when the variables are first needed, and gets the services it requires as arguments.
     * Its variables take precedence over those with the same name added before.
     */
    public function add(Closure $loader): void
    {
        $this->loaders[] = $loader;
    }

    /**
     * Get all the variables
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        foreach ($this->loaders as $i => $loader) {
            $this->vars = [...$this->vars, ...$this->container->call($loader)];
            unset($this->loaders[$i]);
        }

        return $this->vars;
    }
}
