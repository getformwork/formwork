<?php

namespace Formwork\Images\Isobmff;

/**
 * Stores the data of items one after the other in an area of a file
 *
 * @since 2.4.0
 */
final class DataArea
{
    private string $payload = '';

    /**
     * Append the data of an item and get the extents locating it, relative to the start of the area
     *
     * @return list<Extent>
     */
    public function place(string $data): array
    {
        $extents = $data === '' ? [] : [new Extent(strlen($this->payload), strlen($data))];
        $this->payload .= $data;

        return $extents;
    }

    public function payload(): string
    {
        return $this->payload;
    }
}
