<?php

namespace Formwork\Tests\Unit\Pages;

use Formwork\App;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PaginationFactory;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PageCollectionFactory::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageCollectionFactoryTest extends TestCase
{
    use BuildsPages;

    public function testCollectionsHaveTheGivenPagesAndCanBePaginated(): void
    {
        $pages = $this->pagesFromFiles([
            '1-first/default.md'  => "---\ntitle: First\n---\n",
            '2-second/default.md' => "---\ntitle: Second\n---\n",
        ]);

        $pageCollection = new PageCollectionFactory(App::instance()->getService(PaginationFactory::class))
            ->make(['/first/' => $this->pageAt($pages, '/first/'), '/second/' => $this->pageAt($pages, '/second/')]);

        $this->assertSame(['/first/', '/second/'], $pageCollection->keys());
        $this->assertSame(['/second/'], $pageCollection->paginate(1, 2)->keys());
    }
}
