<?php

namespace Formwork\Services\Exceptions;

use Psr\Container\ContainerExceptionInterface;
use RuntimeException;

/**
 * Thrown when a service cannot be resolved
 */
class ServiceResolutionException extends RuntimeException implements ContainerExceptionInterface {}
