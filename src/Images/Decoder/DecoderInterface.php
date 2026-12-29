<?php

namespace Formwork\Images\Decoder;

use Generator;
use UnexpectedValueException;

/**
 * Interface for decoders splitting image data into their parts
 */
interface DecoderInterface
{
    /**
     * Decode image data
     *
     * @throws UnexpectedValueException If the image data is not valid
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function decode(string &$data): Generator;
}
