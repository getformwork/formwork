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

    /**
     * @param string $path        Path of the directory, which is created with the first document if it does not exist
     * @param bool   $prettyPrint Whether to write the documents on multiple lines, so that they are easy to read. Without it the files are smaller
     */
    public function __construct(
        string $path,
        private readonly bool $prettyPrint = true,
    ) {
        parent::__construct($path);
    }

    protected function parse(string $file): array
    {
        return Json::parseFile($file);
    }

    protected function encode(array $data): string
    {
        return Json::encode($data, ['prettyPrint' => $this->prettyPrint]) . "\n";
    }
}
