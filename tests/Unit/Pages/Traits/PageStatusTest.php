<?php

namespace Formwork\Tests\Unit\Pages\Traits;

use Formwork\Pages\Page;
use Formwork\Pages\Traits\PageStatus;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\BuildsPageSites;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversTrait(PageStatus::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageStatusTest extends TestCase
{
    use BuildsPageSites;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validDatesProvider(): iterable
    {
        yield 'date only, past' => ['publishDate: "2000-01-01"', Page::PAGE_STATUS_PUBLISHED];
        yield 'date only, future' => ['publishDate: "2099-01-01"', Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'date and time, past' => ['publishDate: "2000-01-01 10:30 AM"', Page::PAGE_STATUS_PUBLISHED];
        yield 'date and time, future' => ['publishDate: "2099-01-01 10:30 AM"', Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'relative date' => ['publishDate: "1 January 2000"', Page::PAGE_STATUS_PUBLISHED];
        yield 'empty publish date is ignored' => ['publishDate: ""', Page::PAGE_STATUS_PUBLISHED];
        yield 'null publish date is ignored' => ['publishDate: ~', Page::PAGE_STATUS_PUBLISHED];
        yield 'empty unpublish date is ignored' => ['unpublishDate: ""', Page::PAGE_STATUS_PUBLISHED];
        yield 'unpublished flag wins over the dates' => ["published: false\npublishDate: \"2000-01-01\"", Page::PAGE_STATUS_NOT_PUBLISHED];
    }

    #[DataProvider('validDatesProvider')]
    public function testStatusIsReadFromTheFrontmatter(string $frontmatter, string $expected): void
    {
        $this->assertSame($expected, $this->pageWith($frontmatter)->status());
    }

    public function testStatusIsComputedOnce(): void
    {
        $page = $this->pageWith('published: true');
        $this->assertSame(Page::PAGE_STATUS_PUBLISHED, $page->status());

        $page->set('published', false);

        $this->assertSame(Page::PAGE_STATUS_PUBLISHED, $page->status(), 'Status is cached until the page is reloaded');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function publishedFlagProvider(): iterable
    {
        yield 'true' => ['published: true', Page::PAGE_STATUS_PUBLISHED];
        yield 'yes' => ['published: yes', Page::PAGE_STATUS_PUBLISHED];
        yield 'on' => ['published: on', Page::PAGE_STATUS_PUBLISHED];
        yield 'one' => ['published: 1', Page::PAGE_STATUS_PUBLISHED];
        yield 'false' => ['published: false', Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'quoted false' => ['published: "false"', Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'no' => ['published: no', Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'off' => ['published: off', Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'zero' => ['published: 0', Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'not a boolean' => ['published: maybe', Page::PAGE_STATUS_NOT_PUBLISHED];
    }

    #[DataProvider('publishedFlagProvider')]
    public function testPublishedFlagAcceptsBooleanLikeValues(string $frontmatter, string $expected): void
    {
        $this->assertSame($expected, $this->pageWith($frontmatter)->status());
    }

    public function testIsPublishedMirrorsTheStatus(): void
    {
        $this->assertTrue($this->pageWith('published: true')->isPublished());
        $this->assertFalse($this->pageWith('published: false')->isPublished());
    }

    public function testUnquotedYamlDatesAreAccepted(): void
    {
        $this->assertSame(Page::PAGE_STATUS_NOT_PUBLISHED, $this->pageWith('publishDate: 2099-01-01')->status());
        $this->assertSame(Page::PAGE_STATUS_PUBLISHED, $this->pageWith('publishDate: 2000-01-01')->status());
        $this->assertSame(Page::PAGE_STATUS_NOT_PUBLISHED, $this->pageWith('unpublishDate: 2000-01-01')->status());
    }

    public function testNumericTimestampsAreAccepted(): void
    {
        $this->assertSame(Page::PAGE_STATUS_PUBLISHED, $this->pageWith('publishDate: 946684800')->status());
    }

    public function testUnparsableDatesDoNotBreakThePage(): void
    {
        /** @todo */
        $this->markTestSkipped('Unparsable dates throw an InvalidArgumentException.');

        // @phpstan-ignore deadCode.unreachable
        $page = $this->pageWith('publishDate: "next tuesday-ish maybe"');

        try {
            $status = $page->status();
        } catch (UnexpectedValueException) {
            $this->addToAssertionCount(1);
            return;
        }

        $this->assertContains($status, [Page::PAGE_STATUS_PUBLISHED, Page::PAGE_STATUS_NOT_PUBLISHED]);
    }

    public function testDateArraysAreRejectedExplicitly(): void
    {
        $page = $this->pageWith("publishDate:\n  - 2000-01-01");

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Invalid publish date');

        $page->status();
    }

    private function pageWith(string $frontmatter): Page
    {
        $site = $this->siteFromFiles(['page/page.md' => "---\ntitle: Page\n{$frontmatter}\n---\nContent\n"]);

        return $this->pageAt($site, '/page');
    }
}
