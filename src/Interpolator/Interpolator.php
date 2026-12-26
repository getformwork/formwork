<?php

namespace Formwork\Interpolator;

/**
 * Evaluator of the expressions in strings
 */
class Interpolator
{
    /**
     * Interpolate the given string
     *
     * @param array<string, mixed> $vars
     */
    public static function interpolate(string $string, array $vars): mixed
    {
        $nodeInterpolator = new NodeInterpolator(Parser::parseTokenStream(Tokenizer::tokenizeString($string)), $vars);
        return $nodeInterpolator->interpolate();
    }
}
