<?php

namespace Formwork\Images\Transform;

/**
 * Blur algorithms
 */
enum BlurMode: string
{
    case Smooth = 'smooth';
    case Mean = 'mean';
    case Gaussian = 'gaussian';
}
