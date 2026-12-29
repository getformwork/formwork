<?php

namespace Formwork\Images\Transform;

/**
 * Lists the algorithms used to blur an image
 */
enum BlurMode: string
{
    case Smooth = 'smooth';
    case Mean = 'mean';
    case Gaussian = 'gaussian';
}
