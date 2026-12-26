<?php

namespace Formwork\Tests\Unit\Pages;

use Formwork\Pages\PageStatuses;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\Fixtures\PageStatusFixture;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PageStatuses::class)]
final class PageStatusesTest extends TestCase
{
    public function testStatusesCanBeAddedToTheDefaultOnes(): void
    {
        $pageStatuses = new PageStatuses();
        $pageStatuses->add($pageStatus = new PageStatusFixture('protected'));

        $this->assertSame(['draft', 'published', 'scheduled', 'protected'], $pageStatuses->names());
        $this->assertSame($pageStatus, $pageStatuses->get('protected'));
        $this->assertNull($pageStatuses->get('draft'));
        $this->assertNull($pageStatuses->get('unknown'));
    }

    public function testDefaultStatusesCannotBeReplaced(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PageStatuses()->add(new PageStatusFixture('draft'));
    }
}
