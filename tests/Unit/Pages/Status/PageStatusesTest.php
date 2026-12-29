<?php

namespace Formwork\Tests\Unit\Pages\Status;

use Formwork\Config\Config;
use Formwork\Pages\Status\PageSchedule;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\Fixtures\PageStatusFixture;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(PageStatuses::class)]
final class PageStatusesTest extends TestCase
{
    public function testStatusesCanBeAddedToTheDefaultOnes(): void
    {
        $pageStatuses = new PageStatuses(new Config());
        $pageStatuses->add($pageStatus = new PageStatusFixture('protected'));

        $this->assertSame(['draft', 'published', 'scheduled', 'protected'], $pageStatuses->names());
        $this->assertSame($pageStatus, $pageStatuses->get('protected'));
        $this->assertNull($pageStatuses->get('draft'));
        $this->assertNull($pageStatuses->get('unknown'));
    }

    public function testDefaultStatusesCannotBeReplaced(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PageStatuses(new Config())->add(new PageStatusFixture('draft'));
    }

    #[DataProvider('statusesProvider')]
    public function testOnlyTheScheduledStatusDependsOnTheSchedule(mixed $status, bool $whenCurrent, bool $whenExpired): void
    {
        $pageStatuses = new PageStatuses(new Config());
        $pageStatuses->add(new PageStatusFixture('protected'));
        $pageStatuses->add(new PageStatusFixture('staged', isPublished: false));

        $this->assertSame($whenCurrent, $pageStatuses->isPublished($status, new PageSchedule(1, null, [])));
        $this->assertSame($whenExpired, $pageStatuses->isPublished($status, new PageSchedule(null, 1, [])));
    }

    /**
     * @return iterable<string, array{mixed, bool, bool}>
     */
    public static function statusesProvider(): iterable
    {
        yield 'draft' => ['draft', false, false];
        yield 'published' => ['published', true, true];
        yield 'scheduled' => ['scheduled', true, false];
        yield 'added and published' => ['protected', true, true];
        yield 'added and not published' => ['staged', false, false];
        yield 'unknown' => ['unknown', false, false];
        yield 'not a string' => [[], false, false];
    }
}
