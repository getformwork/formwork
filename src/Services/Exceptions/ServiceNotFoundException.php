<?php

namespace Formwork\Services\Exceptions;

use LogicException;
use Psr\Container\NotFoundExceptionInterface;

/**
 * Thrown when a service is not defined
 */
class ServiceNotFoundException extends LogicException implements NotFoundExceptionInterface {}
