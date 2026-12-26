<?php

namespace Formwork\Cache\Exceptions;

use InvalidArgumentException;
use Psr\SimpleCache\InvalidArgumentException as PsrInvalidArgumentException;

/**
 * Thrown when a cache key is not valid
 */
class InvalidKeyException extends InvalidArgumentException implements PsrInvalidArgumentException {}
