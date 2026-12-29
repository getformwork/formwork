<?php

namespace Formwork\Images\ColorProfile;

/**
 * Lists the rendering intents of ICC profiles
 */
enum RenderingIntent
{
    case Perceptual;
    case MediaRelative;
    case Saturation;
    case IccAbsolute;
}
