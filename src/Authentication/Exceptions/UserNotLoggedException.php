<?php

namespace Formwork\Authentication\Exceptions;

use RuntimeException;

/**
 * Thrown when an action requires a logged in user
 *
 * @since 2.3.0
 */
class UserNotLoggedException extends RuntimeException {}
