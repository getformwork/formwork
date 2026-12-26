<?php

namespace Formwork\Sanitizer;

/**
 * Ways to treat the elements which are not allowed
 */
enum SanitizeElementsMethod
{
    case Remove;
    case Escape;
}
