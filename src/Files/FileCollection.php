<?php

namespace Formwork\Files;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Utils\Arr;

/**
 * Collection of files by name
 *
 * @extends AbstractCollection<File>
 */
#[Collection(dataType: File::class, associative: true)]
class FileCollection extends AbstractCollection
{
    /**
     * @param array<string, File>|list<File> $data
     */
    public function __construct(array $data = [])
    {
        if (array_is_list($data)) {
            $data = Arr::mapKeys($data, fn($key, File $file) => $file->name());
        }

        parent::__construct($data);
    }
}
