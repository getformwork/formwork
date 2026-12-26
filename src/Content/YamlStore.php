<?php

namespace Formwork\Content;

use Formwork\Parsers\Yaml;

/**
 * Documents kept in a folder, one for each YAML file
 *
 * @internal
 *
 * @since 3.0.0
 */
final class YamlStore extends AbstractStore
{
    protected const string EXTENSION = 'yaml';

    protected function parse(string $file): array
    {
        return (array) Yaml::parseFile($file);
    }

    protected function encode(array $data): string
    {
        return Yaml::encode($data);
    }
}
