<?php

namespace Formwork\Tests\Unit;

use Formwork\App;
use Formwork\Cache\CacheManager;
use Formwork\Config\Config;
use Formwork\Content\ContentServiceProvider;
use Formwork\Content\ContentTypes;
use Formwork\Events\EventDispatcher;
use Formwork\Languages\Languages;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PageFactory;
use Formwork\Pages\Pages;
use Formwork\Pages\PaginationFactory;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Site;
use Formwork\Templates\Templates;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ContentServiceProvider::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class SiteServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FileSystem::createDirectory(TESTS_TMP_PATH . '/content/about', recursive: true);
        FileSystem::write(TESTS_TMP_PATH . '/content/about/page.md', "---\ntitle: About\n---\nAbout content\n");
    }

    public function testSiteIsBuiltFromTheSiteConfig(): void
    {
        $site = $this->container(['title' => 'My site', 'routeAliases' => ['/old/' => '/about/']])->get(Site::class);

        $this->assertSame('My site', $site->get('title'));
        $this->assertSame('/about/', $site->resolveRouteAlias('old'));
    }

    public function testContentPathCannotBeOverriddenByTheSiteConfig(): void
    {
        $pages = $this->container(['title' => 'My site', 'contentPath' => '/etc'])->get(ContentTypes::class)->get('pages');

        $this->assertInstanceOf(Pages::class, $pages);
        $this->assertSame(TESTS_TMP_PATH . '/content/', $pages->path());
    }

    public function testPagesOfTheContentPathAreAvailable(): void
    {
        $pages = $this->container(['title' => 'My site'])->get(Pages::class);

        $this->assertSame('/about/', $pages->find('/about')?->route());
    }

    public function testSiteIsResolvedOnlyOnce(): void
    {
        $container = $this->container(['title' => 'My site']);

        $this->assertSame($container->get(Site::class), $container->get(Site::class));
    }

    /**
     * @param array<string, mixed> $site
     */
    private function container(array $site): Container
    {
        $config = new Config(['system' => ['charset' => 'utf-8', 'date' => ['dateFormat' => 'Y-m-d', 'datetimeFormat' => 'Y-m-d H:i'], 'pages' => ['path' => TESTS_TMP_PATH . '/content', 'content' => ['extension' => '.md']]], 'site' => $site], resolved: true);

        $container = new Container();
        new ContentServiceProvider()->register($container);
        $container->define(Container::class, $container);
        $container->define(App::class, App::instance());
        $container->define(Config::class, $config);
        $container->define(EventDispatcher::class, App::instance()->events());
        $container->define(CacheManager::class, App::instance()->getService(CacheManager::class));
        $container->define(Languages::class, App::instance()->languages());
        $container->define(Templates::class, App::instance()->templates());
        $container->define(Schemes::class, App::instance()->schemes());
        $container->define(PageFactory::class, App::instance()->getService(PageFactory::class));
        $container->define(PageCollectionFactory::class, App::instance()->getService(PageCollectionFactory::class));
        $container->define(PaginationFactory::class, App::instance()->getService(PaginationFactory::class));

        return $container;
    }
}
