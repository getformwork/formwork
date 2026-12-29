<?php

namespace Formwork\Interpolator;

use Formwork\Interpolator\Nodes\AbstractNode;

/**
 * Interface for expression parsers
 */
interface ParserInterface
{
    public function __construct(TokenStream $tokenStream);

    /**
     * Parse the tokens
     */
    public function parse(): AbstractNode;

    /**
     * Parse the given token stream
     */
    public static function parseTokenStream(TokenStream $tokenStream): AbstractNode;
}
