<?php

namespace Formwork\Fields\Exceptions;

use RuntimeException;

/**
 * Thrown when a scheme, a validation or a dynamic value refers to itself
 */
class RecursionException extends RuntimeException {}
