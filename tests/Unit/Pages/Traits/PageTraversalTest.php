<?php

namespace Formwork\Tests\Unit\Pages\Traits;

use Formwork\Pages\Page;
use Formwork\Pages\Pages;
use Formwork\Pages\Traits\PageTraversal;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\BuildsPages;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversTrait;

#[CoversTrait(PageTraversal::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageTraversalTest extends TestCase
{
    use BuildsPages;

    private Pages $pages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pages = $this->pagesFromFiles([
            '1-first/page.md'                 => "---\ntitle: First\n---\n",
            '2-second/page.md'                => "---\ntitle: Second\n---\n",
            '2-second/1-child-a/page.md'      => "---\ntitle: Child A\n---\n",
            '2-second/2-child-b/page.md'      => "---\ntitle: Child B\n---\n",
            '2-second/2-child-b/deep/page.md' => "---\ntitle: Deep\n---\n",
            '3-third/page.md'                 => "---\ntitle: Third\n---\n",
        ]);
    }

    public function testPagesOfTheFirstLevelHaveNoParent(): void
    {
        $this->assertNull($this->page('/first')->parent());
    }

    public function testParentOfNestedPagesIsThePageContainingThem(): void
    {
        $this->assertSame($this->page('/second'), $this->page('/second/child-a')->parent());
    }

    public function testChildrenAreDirectDescendantsInFilesystemOrder(): void
    {
        $this->assertSame(['/second/child-a/', '/second/child-b/'], array_values($this->page('/second')->children()->everyItem()->route()->toArray()));
        $this->assertTrue($this->page('/second')->hasChildren());
        $this->assertFalse($this->page('/first')->hasChildren());
    }

    public function testChildrenAreCached(): void
    {
        $page = $this->page('/second');

        $this->assertSame($page->children(), $page->children());
    }

    public function testDescendantsIncludeEveryLevel(): void
    {
        $descendants = array_values($this->page('/second')->descendants()->everyItem()->route()->toArray());

        $this->assertEqualsCanonicalizing(['/second/child-a/', '/second/child-b/', '/second/child-b/deep/'], $descendants);
        $this->assertTrue($this->page('/third')->descendants()->isEmpty());
    }

    public function testIsDescendantOfFollowsTheWholeChain(): void
    {
        $page = $this->page('/second/child-b/deep');

        $this->assertTrue($page->isDescendantOf($this->page('/second/child-b')));
        $this->assertTrue($page->isDescendantOf($this->page('/second')));
        $this->assertFalse($page->isDescendantOf($this->page('/first')));
        $this->assertFalse($page->isDescendantOf($page));
        $this->assertFalse($this->page('/second')->isDescendantOf($page));
    }

    public function testAncestorsAreOrderedFromTheClosest(): void
    {
        $ancestors = $this->page('/second/child-b/deep')->ancestors();

        $this->assertSame(
            [$this->page('/second/child-b'), $this->page('/second')],
            $ancestors->values(),
        );
        $this->assertTrue($this->page('/second')->ancestors()->isEmpty());
    }

    public function testLevelStartsFromOne(): void
    {
        $this->assertSame(1, $this->page('/first')->level());
        $this->assertSame(2, $this->page('/second/child-a')->level());
        $this->assertSame(3, $this->page('/second/child-b/deep')->level());
    }

    public function testSiblingsExcludeThePageItself(): void
    {
        $siblings = $this->page('/second')->siblings();

        $this->assertSame(['/first/', '/third/'], array_values($siblings->everyItem()->route()->toArray()));
        $this->assertFalse($this->page('/second')->siblings()->contains($this->page('/second')));
    }

    public function testInclusiveSiblingsContainThePageItself(): void
    {
        $this->assertSame(['/first/', '/second/', '/third/'], array_values($this->page('/second')->inclusiveSiblings()->everyItem()->route()->toArray()));
    }

    public function testOnlyChildrenHaveNoSiblings(): void
    {
        $pages = $this->pagesFromFiles(['only/page.md' => "---\ntitle: Only\n---\n"]);

        $page = $this->pageAt($pages, '/only');
        $this->assertTrue($page->siblings()->isEmpty());
        $this->assertNull($page->previousSibling());
        $this->assertNull($page->nextSibling());
    }

    public function testIndexIsThePositionAmongSiblings(): void
    {
        $this->assertSame(0, $this->page('/first')->index());
        $this->assertSame(1, $this->page('/second')->index());
        $this->assertSame(2, $this->page('/third')->index());
        $this->assertSame(1, $this->page('/second/child-b')->index());
    }

    public function testNeighbouringSiblingsAreThePreviousAndNextOnes(): void
    {
        $page = $this->page('/second');

        $this->assertSame($this->page('/first'), $page->previousSibling());
        $this->assertSame($this->page('/third'), $page->nextSibling());
    }

    public function testTheFirstPageHasNoPreviousSibling(): void
    {
        $this->assertNull($this->page('/first')->previousSibling());
    }

    public function testTheLastPageHasNoNextSibling(): void
    {
        $this->assertNull($this->page('/third')->nextSibling());
    }

    public function testNestedFirstAndLastPagesHaveNoOutOfRangeSiblings(): void
    {
        $this->assertNull($this->page('/second/child-a')->previousSibling());
        $this->assertNull($this->page('/second/child-b')->nextSibling());
    }

    private function page(string $route): Page
    {
        return $this->pageAt($this->pages, $route);
    }
}
