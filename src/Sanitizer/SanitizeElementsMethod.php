<?php

namespace Formwork\Sanitizer;

/**
 * Lists the ways to handle the elements which are not allowed
 */
enum SanitizeElementsMethod
{
    case Remove;
    case Escape;
}
