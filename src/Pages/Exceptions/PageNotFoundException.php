<?php

namespace Formwork\Pages\Exceptions;

use RuntimeException;

/**
 * Thrown when a page does not exist, also by the controllers of the templates to display the error page in place of the current one
 */
class PageNotFoundException extends RuntimeException {}
