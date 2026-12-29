<?php

namespace Formwork\Config\Exceptions;

use RuntimeException;

/**
 * Thrown when the configuration is read before being resolved
 */
class UnresolvedConfigException extends RuntimeException {}
