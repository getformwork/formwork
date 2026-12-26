<?php

namespace Formwork\Interpolator;

/**
 * Interface for expression tokenizers
 */
interface TokenizerInterface
{
    public function __construct(string $input);

    /**
     * Tokenize the input
     */
    public function tokenize(): TokenStream;

    /**
     * Tokenize a string
     */
    public static function tokenizeString(string $string): TokenStream;
}
