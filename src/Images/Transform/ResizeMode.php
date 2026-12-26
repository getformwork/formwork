<?php

namespace Formwork\Images\Transform;

/**
 * Ways to fit an image into the given dimensions
 */
enum ResizeMode: string
{
    case Fill = 'fill';
    case Cover = 'cover';
    case Contain = 'contain';
    case Center = 'center';
}
