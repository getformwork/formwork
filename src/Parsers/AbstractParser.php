<?php

namespace Formwork\Parsers;

use Formwork\Parsers\Exceptions\ParseException;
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
     *
     * @throws ParseException If the string is not valid
     */
    abstract public static function parse(string $input, array $options = []): mixed;

    /**
     * Parse a file
     *
     * @param array<string, mixed> $options
     *
     * @throws ParseException If the content of the file is not valid
     */
    public static function parseFile(string $file, array $options = []): mixed
    {
        try {
            return static::parse(FileSystem::read($file), $options);
        } catch (ParseException $e) {
            throw $e->withPosition($file, $e->parsedLine());
        }
    }
}
