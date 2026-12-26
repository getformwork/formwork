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
     * Parse a string
     *
     * @param array<string, mixed> $options
     */
    abstract public static function parse(string $input, array $options = []): mixed;

    /**
     * Parse a file
     *
     * @param array<string, mixed> $options
     */
    public static function parseFile(string $file, array $options = []): mixed
    {
        return static::parse(FileSystem::read($file), $options);
    }
}
