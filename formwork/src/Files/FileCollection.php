<?php

namespace Formwork\Files;

use Formwork\Collections\AbstractCollection;
use Formwork\Utils\Arr;

/**
 * @extends AbstractCollection<File>
 */
class FileCollection extends AbstractCollection
{
    protected bool $associative = true;

    protected ?string $dataType = File::class;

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
