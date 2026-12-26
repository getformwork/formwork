<?php

namespace Formwork\Tests\Unit\Fields\Layout;

use Formwork\Fields\Layout\LayoutItem;
use Formwork\Fields\Layout\Tab;
use Formwork\Tests\TestCase;
use Formwork\Translations\Translations;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Tab::class)]
#[CoversClass(LayoutItem::class)]
final class TabTest extends TestCase
{
    use ProvidesLayoutItemTests;

    protected function createItem(array $data, Translations $translations): Tab
    {
        return new Tab($data, $translations);
    }
}
