<?php

namespace Formwork\Tests\Unit\Data\Traits;

use Formwork\Data\Traits\DataIterator;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Data\Fixtures\DataIteratorFixture;
use PHPUnit\Framework\Attributes\CoversTrait;

#[CoversTrait(DataIterator::class)]
final class DataIteratorTest extends TestCase
{
    public function testIterationVisitsEveryKeyAndValue(): void
    {
        $data = ['key1' => 'value1', 'key2' => 'value2', 'key3' => 'value3'];
        $fixture = new DataIteratorFixture($data);
        $iteratedData = [];
        foreach ($fixture as $key => $value) {
            $iteratedData[$key] = $value;
        }
        $this->assertSame($data, $iteratedData);
    }

    public function testIterationsCanBeNested(): void
    {
        $fixture = new DataIteratorFixture(['a' => '1', 'b' => '2']);

        $pairs = [];
        foreach ($fixture as $outerKey => $outerValue) {
            foreach ($fixture as $innerValue) {
                $pairs[] = "{$outerKey}:{$outerValue}{$innerValue}";
            }
        }

        $this->assertSame(['a:11', 'a:12', 'b:21', 'b:22'], $pairs);
    }
}
