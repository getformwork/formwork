<?php

namespace Formwork\Utils;

use LogicException;

/**
 * Prevents creating instances of a class with only static methods
 */
trait StaticClass
{
    final public function __construct()
    {
        throw new LogicException(sprintf('Cannot construct %s, the class is static', static::class));
    }
}
