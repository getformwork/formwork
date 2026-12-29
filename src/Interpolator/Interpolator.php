<?php

namespace Formwork\Interpolator;

/**
 * Evaluates the expressions written in configuration files and schemes
 */
final class Interpolator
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
