<?php

namespace Formwork\Images\Binary;

/**
 * Lists the orders in which bytes can be stored
 *
 * @since 2.4.0
 */
enum Endianness
{
    case Big;
    case Little;
}
