<?php

namespace Formwork\Content\Store;

use Formwork\Parsers\Json;

/**
 * Reads and writes documents kept in JSON files
 *
 * @since 3.0.0
 */
final class JsonStore extends AbstractStore
{
    protected const string EXTENSION = 'json';

    protected function parse(string $file): array
    {
        return Json::parseFile($file);
    }

    protected function encode(array $data): string
    {
        return Json::encode($data, ['prettyPrint' => true]) . "\n";
    }
}
