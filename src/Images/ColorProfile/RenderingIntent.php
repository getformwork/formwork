<?php

namespace Formwork\Images\ColorProfile;

/**
 * Rendering intents of ICC profiles
 */
enum RenderingIntent
{
    case Perceptual;
    case MediaRelative;
    case Saturation;
    case IccAbsolute;
}
