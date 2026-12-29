<?php

namespace Formwork\Images\Transform;

/**
 * Lists the directions in which an image can be flipped
 */
enum FlipDirection: string
{
    case Horizontal = 'horizontal';
    case Vertical = 'vertical';
    case Both = 'both';
}
