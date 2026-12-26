<?php

namespace Formwork\Images\Isobmff;

/**
 * Interface for objects which can be encoded as a box
 *
 * @since 2.4.0
 */
interface Encodable
{
    /**
     * Convert the object to a generic box
     */
    public function toBox(): Box;
}
