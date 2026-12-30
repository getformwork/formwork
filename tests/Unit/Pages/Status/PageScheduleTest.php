<?php

namespace Formwork\Tests\Unit\Pages\Status;

use Formwork\Pages\Status\PageSchedule;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(PageSchedule::class)]
final class PageScheduleTest extends TestCase
{
    private const int NOW = 1750000000;

    /**
     * @return iterable<string, array{mixed, mixed, bool, int|null}>
     */
    public static function datesProvider(): iterable
    {
        yield 'no dates' => [null, '', true, null];
        yield 'published in the past' => ['2000-01-01', null, true, null];
        yield 'published in the past with an unquoted date' => [946684800, null, true, null];
        yield 'published in the future' => [self::NOW + 10, null, false, self::NOW + 11];
        yield 'published right now' => [self::NOW, null, false, self::NOW + 1];
        yield 'published in the future with a string' => ['2099-01-01 10:30 AM', null, false, strtotime('2099-01-01 10:30 AM') + 1];
        yield 'unpublished in the future' => [null, self::NOW + 10, true, self::NOW + 10];
        yield 'unpublished in the past' => [null, '2000-01-01', false, null];
        yield 'unpublished right now' => [null, self::NOW, false, null];
        yield 'inside the window' => ['1 January 2000', self::NOW + 10, true, self::NOW + 10];
        yield 'before the window' => [self::NOW + 5, self::NOW + 10, false, self::NOW + 6];
        yield 'after the window' => ['2000-01-01', '2001-01-01', false, null];
        yield 'publish date which cannot be read' => ['next tuesday-ish maybe', null, false, null];
        yield 'unpublish date which cannot be read' => [null, 'next tuesday-ish maybe', false, null];
        yield 'dates which are not strings' => [['2000-01-01'], null, false, null];
    }

    #[DataProvider('datesProvider')]
    public function testDatesDetermineWhenThePageIsPublished(mixed $publishDate, mixed $unpublishDate, bool $isPublished, ?int $nextChange): void
    {
        $pageSchedule = new PageSchedule($publishDate, $unpublishDate, ['Y-m-d', 'Y-m-d h:i A']);

        $this->assertSame($isPublished, $pageSchedule->isPublished(self::NOW));
        $this->assertSame($nextChange, $pageSchedule->nextChange(self::NOW));
    }

    public function testPublishTimeDoesNotDependOnTheUnpublishDate(): void
    {
        $formats = ['Y-m-d'];

        $this->assertSame(strtotime('2000-01-01'), new PageSchedule('2000-01-01', 'wrong', $formats)->publishTime());
        $this->assertSame(self::NOW, new PageSchedule(self::NOW, null, $formats)->publishTime());
        $this->assertNull(new PageSchedule('wrong', null, $formats)->publishTime());
        $this->assertNull(new PageSchedule('', null, $formats)->publishTime());
    }
}
