<?php

namespace Formwork\Http\Exceptions;

use Formwork\Translations\Exceptions\TranslatedException;

/**
 * Base class of the exceptions thrown when a file cannot be uploaded
 *
 * @since 3.0.0
 */
abstract class UploadException extends TranslatedException {}
