<?php

namespace Formwork\Services\Exceptions;

use LogicException;
use Psr\Container\ContainerExceptionInterface;

/**
 * Thrown when the container is not used correctly
 */
class ContainerException extends LogicException implements ContainerExceptionInterface {}
