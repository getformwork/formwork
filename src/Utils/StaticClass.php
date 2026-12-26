<?php

namespace Formwork\Utils;

use LogicException;

/**
 * Prevention of the creation of instances of a static class
 */
trait StaticClass
{
    final public function __construct()
    {
        throw new LogicException(sprintf('Cannot construct %s, the class is static', static::class));
    }
}
