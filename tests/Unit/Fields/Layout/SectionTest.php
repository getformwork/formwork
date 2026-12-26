<?php

namespace Formwork\Tests\Unit\Fields\Layout;

use Formwork\Fields\Layout\LayoutItem;
use Formwork\Fields\Layout\Section;
use Formwork\Tests\TestCase;
use Formwork\Translations\Translations;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Section::class)]
#[CoversClass(LayoutItem::class)]
final class SectionTest extends TestCase
{
    use ProvidesLayoutItemTests;

    protected function createItem(array $data, Translations $translations): Section
    {
        return new Section($data, $translations);
    }
}
