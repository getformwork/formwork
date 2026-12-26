<?php

namespace Formwork\Parsers;

use Formwork\Utils\FileSystem;
use Formwork\Utils\StaticClass;

/**
 * Base class of all parsers
 */
abstract class AbstractParser
{
    use StaticClass;

    /**
     * Parse input from a string
     *
     * @param array<string, mixed> $options
     */
    abstract public static function parse(string $input, array $options = []): mixed;

    /**
     * Parse file contents
     *
     * @param array<string, mixed> $options
     */
    public static function parseFile(string $file, array $options = []): mixed
    {
        return static::parse(FileSystem::read($file), $options);
    }
}
