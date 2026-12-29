<?php

namespace Formwork\Parsers;

use Formwork\Parsers\Exceptions\ParseException;
use Symfony\Component\Yaml\Exception\ParseException as SymfonyParseException;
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
     * @throws ParseException If the string is not valid YAML
     *
     * @return array<string, mixed>
     */
    public static function parse(string $input, array $options = []): array
    {
        try {
            return (array) SymfonyYaml::parse($input);
        } catch (SymfonyParseException $e) {
            $line = $e->getParsedLine();

            // The line is added to the message by our exception, which may change it
            $e->setParsedLine(-1);
            $reason = $e->getMessage();
            $e->setParsedLine($line);

            throw new ParseException($reason, $line > 0 ? $line : null, previous: $e);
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
