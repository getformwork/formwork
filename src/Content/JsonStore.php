<?php

namespace Formwork\Content;

use Formwork\Parsers\Json;
use JsonException;
use UnexpectedValueException;

/**
 * Documents kept in a folder, one for each JSON file
 *
 * @internal
 *
 * @since 3.0.0
 */
final class JsonStore extends AbstractStore
{
    protected const string EXTENSION = 'json';

    protected function parse(string $file): array
    {
        try {
            return Json::parseFile($file);
        } catch (JsonException $e) {
            throw new UnexpectedValueException(sprintf('Invalid JSON in "%s": %s', $file, $e->getMessage()), previous: $e);
        }
    }

    protected function encode(array $data): string
    {
        return Json::encode($data, ['prettyPrint' => true]) . "\n";
    }
}
