<?php

namespace Formwork\Parsers;

use Formwork\Utils\FileSystem;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml as SymfonyYaml;

/**
 * Parses YAML strings and files into arrays and encodes data as YAML
 */
final class Yaml extends AbstractEncoder
{
    /**
     * Parse a YAML string
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public static function parse(string $input, array $options = []): array
    {
        return (array) SymfonyYaml::parse($input);
    }

    /**
     * Parse a YAML file
     *
     * @param array<string, mixed> $options
     */
    public static function parseFile(string $file, array $options = []): mixed
    {
        try {
            return self::parse(FileSystem::read($file), $options);
        } catch (ParseException $e) {
            $e->setParsedFile($file);
            throw $e;
        }
    }

    /**
     * Encode data to YAML format
     *
     * @param array<string, mixed> $options
     */
    public static function encode(mixed $data, array $options = []): string
    {
        if (empty($data)) {
            return '';
        }
        return SymfonyYaml::dump($data, inline: PHP_INT_MAX, flags: SymfonyYaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
    }
}
