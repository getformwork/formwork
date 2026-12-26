<?php

namespace Formwork\Images\ColorProfile;

/**
 * Device classes of ICC profiles
 */
enum DeviceClass
{
    case Input;
    case Display;
    case Output;
    case Link;
    case ColorSpace;
    case AbstractProfile;
    case NamedColor;
}
