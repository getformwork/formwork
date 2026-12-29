<?php

namespace Formwork\Tests\Unit\Data\Fixtures;

use Formwork\Data\Traits\DataIterator;
use IteratorAggregate;

/**
 * @implements IteratorAggregate<string, string>
 */
class DataIteratorFixture implements IteratorAggregate
{
    use DataIterator;

    /**
     * @param array<string, string> $data
     */
    public function __construct(array $data = [])
    {
        $this->data = $data;
    }
}
