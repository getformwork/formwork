<?php

namespace Formwork\Metadata;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Groups metadata entries, such as meta tags, and sets their values
 *
 * @extends AbstractCollection<Metadata>
 */
#[Collection(dataType: Metadata::class, associative: true, mutable: true)]
class MetadataCollection extends AbstractCollection
{
    /**
     * @param array<Metadata> $data
     */
    public function __construct(array $data)
    {
        parent::__construct();
        $this->setMultiple($data);
    }

    /**
     * Set multiple metadata
     *
     * @param array<string, string> $keysAndValues
     */
    // @phpstan-ignore method.childParameterType
    public function setMultiple(array $keysAndValues): void
    {
        // @phpstan-ignore argument.type
        parent::setMultiple($keysAndValues);
    }

    /**
     * Set a metadata
     *
     * @param string $value
     */
    // @phpstan-ignore method.childParameterType
    public function set(string $key, $value): void
    {
        $this->data[$key] = new Metadata($key, $value);
    }
}
