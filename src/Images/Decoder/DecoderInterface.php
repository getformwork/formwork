<?php

namespace Formwork\Images\Decoder;

use Generator;

/**
 * Interface for decoders splitting image data into their parts
 */
interface DecoderInterface
{
    /**
     * Decode image data
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function decode(string &$data): Generator;
}
