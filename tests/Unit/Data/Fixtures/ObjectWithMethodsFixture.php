<?php

namespace Formwork\Tests\Unit\Data\Fixtures;

use Formwork\Data\Traits\Methods;
use Closure;

final class ObjectWithMethodsFixture
{
    use Methods;

    /**
     * @param array<string, Closure> $methods
     */
    public function __construct(array $methods = [])
    {
        $this->methods = $methods;
    }

    /**
     * @param list<mixed> $arguments
     */
    public function invoke(string $method, array $arguments = []): mixed
    {
        return $this->callMethod($method, $arguments);
    }
}
