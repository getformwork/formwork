<?php

namespace Formwork\Images\Transform;

/**
 * Lists the ways an image can fit the given width and height
 */
enum ResizeMode: string
{
    case Fill = 'fill';
    case Cover = 'cover';
    case Contain = 'contain';
    case Center = 'center';
}
