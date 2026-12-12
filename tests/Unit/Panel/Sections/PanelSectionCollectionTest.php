<?php

namespace Formwork\Tests\Unit\Panel\Sections;

use Closure;
use Formwork\Panel\Sections\PanelSection;
use Formwork\Panel\Sections\PanelSectionCollection;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PanelSectionCollection::class)]
final class PanelSectionCollectionTest extends TestCase
{
    public function testSectionsAreBuiltFromArraysKeyedById(): void
    {
        $sections = PanelSectionCollection::fromArray(['first' => ['view' => '@panel.first'], 'second' => ['view' => '@panel.second']]);

        $this->assertSame(['first', 'second'], $sections->keys());
        $this->assertInstanceOf(PanelSection::class, $first = $sections->get('first'));
        $this->assertSame('first', $first->id());
        $this->assertSame(['first' => ['view' => '@panel.first', 'id' => 'first'], 'second' => ['view' => '@panel.second', 'id' => 'second']], $sections->toArray());
    }

    public function testHiddenSectionsAndSectionsWithoutTheNeededPermissionsAreNotAvailable(): void
    {
        $sections = PanelSectionCollection::fromArray([
            'first'  => ['view' => '@panel.first'],
            'second' => ['view' => '@panel.second', 'visible' => false],
            'third'  => ['view' => '@panel.third', 'permissions' => 'panel.foo'],
            'fourth' => ['view' => '@panel.fourth', 'permissions' => 'panel.bar'],
        ]);

        $this->assertSame(['first', 'fourth'], $sections->available(fn(string $permission) => $permission === 'panel.bar')->keys());
    }

    public function testEverySectionIsResolved(): void
    {
        $sections = PanelSectionCollection::fromArray(['first' => ['view' => '@panel.first', 'title' => fn() => 'First']]);

        $this->assertSame('First', $sections->resolve(fn(Closure $closure) => $closure())->get('first')?->title());
    }
}
