<?php

namespace Formwork\Tests\Unit\Utils\Fixtures;

use Formwork\Data\Traits\DataIterator;
use IteratorAggregate;

/**
 * @implements IteratorAggregate<array-key, ArrayableFixture|string>
 */
final class TraversableFixture implements IteratorAggregate
{
    use DataIterator;

    /**
     * @param array<array-key, ArrayableFixture|string> $data
     */
    public function __construct(array $data)
    {
        $this->data = $data;
    }
}
