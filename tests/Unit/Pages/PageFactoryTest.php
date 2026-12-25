<?php

namespace Formwork\Tests\Unit\Pages;

use Formwork\App;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PageFactory;
use Formwork\Pages\PaginationFactory;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PageFactory::class)]
#[CoversClass(PageCollectionFactory::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageFactoryTest extends TestCase
{
    use BuildsPages;

    private App $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = App::instance();
    }

    public function testFactoriesBuildTheExpectedPageObjects(): void
    {
        $pageFactory = new PageFactory($this->app->getService(Container::class));
        $pageCollectionFactory = new PageCollectionFactory($this->app->getService(PaginationFactory::class));

        $page = $pageFactory->make([], $this->pagesFromFixture());
        $pageCollection = $pageCollectionFactory->make([]);

        $this->assertInstanceOf(Page::class, $page);
        $this->assertTrue($page->isEmpty());
        $this->assertInstanceOf(PageCollection::class, $pageCollection);
        $this->assertTrue($pageCollection->isEmpty());
    }
}
