<?php

namespace Formwork\View\Exceptions;

use Formwork\Utils\Exceptions\FileNotFoundException;

/**
 * Thrown when the file of a view does not exist
 *
 * @since 2.3.0
 */
class ViewResolutionException extends FileNotFoundException {}
