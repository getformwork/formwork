<?php

namespace Formwork\Tests\Unit\Controllers;

use Formwork\Cache\AbstractCache;
use Formwork\Cache\ArrayCache;
use Formwork\Cache\CacheItem;
use Formwork\Cms\App;
use Formwork\Cms\Site;
use Formwork\Controllers\PageController;
use Formwork\Events\EventDispatcher;
use Formwork\Http\FileResponse;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Languages\Languages;
use Formwork\Pages\Events\PageOutputEvent;
use Formwork\Router\RouteParams;
use Formwork\Router\Router;
use Formwork\Statistics\Statistics;
use Formwork\Templates\Template;
use Formwork\Templates\Templates;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\BuildsPageSites;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translation;
use Formwork\Users\User;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Formwork\View\ViewFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

#[CoversClass(PageController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageControllerTest extends TestCase
{
    use BuildsControllers;
    use BuildsPageSites;

    private Site $site;

    /**
     * @var array<string, mixed>
     */
    private array $siteSettings = [];

    private ArrayCache $cache;

    private ?User $loggedInUser = null;

    private ?Languages $languages = null;

    private Statistics $statistics;

    private string $statisticsPath;

    private int $renderedPages = 0;

    private EventDispatcher $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->site = $this->siteFromFiles([
            'index/page.md'                    => "---\ntitle: Home\n---\nHome content\n",
            'about/page.md'                    => "---\ntitle: About us\n---\nAbout content\n",
            'about/diagram.svg'                => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            'draft/page.md'                    => "---\ntitle: Draft\npublished: false\n---\nDraft content\n",
            'draft/secret.svg'                 => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            'hidden/page.md'                   => "---\ntitle: Hidden\nroutable: false\n---\nHidden content\n",
            'hidden/secret.svg'                => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            'canonical/page.md'                => "---\ntitle: Canonical\ncanonicalRoute: /about/\n---\nCanonical content\n",
            'blog/blog.md'                     => "---\ntitle: Blog\n---\nBlog content\n",
            'blog/20240101-first-post/post.md' => "---\ntitle: First post\n---\nPost content\n",
            'empty-blog/blog.md'               => "---\ntitle: Empty blog\n---\nEmpty blog content\n",
            'error/page.md'                    => "---\ntitle: Not found\nroutable: false\nresponseStatus: 404\n---\nThis page does not exist\n",
        ]);

        $this->cache = new ArrayCache();
        $this->statisticsPath = TESTS_TMP_PATH . '/statistics';

        $request = new Request(server: ['REMOTE_ADDR' => '203.0.113.7', 'REQUEST_METHOD' => 'GET', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0']);
        $options = App::instance()->config()->getArray('site.statistics');
        $this->statistics = new Statistics([...$options, 'path' => $this->statisticsPath], $request, new Translation('en', []));

        $this->renderedPages = 0;
        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->on('pageOutput', function (PageOutputEvent $pageOutputEvent): void {
            ++$this->renderedPages;
        });
    }

    public function testPublishedPagesAreRendered(): void
    {
        $response = $this->load('/about/');

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertStringContainsString('About us', $response->content());
        $this->assertStringContainsString('<!DOCTYPE html>', $response->content());
    }

    public function testTheIndexPageIsUsedWhenNoPageIsRequested(): void
    {
        $response = $this->load(null);

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertStringContainsString('Home content', $response->content());
    }

    public function testUnpublishedPagesAreNotRevealed(): void
    {
        $response = $this->load('/draft/');

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertStringNotContainsString('Draft content', $response->content());
    }

    public function testUnknownRoutesRenderTheErrorPage(): void
    {
        $response = $this->load('/does-not-exist/');

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertStringContainsString('This page does not exist', $response->content());
    }

    public function testErrorActionRendersTheErrorPage(): void
    {
        $response = $this->controller()->error();

        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    public function testFilesOfAPageAreServedByTheirRoute(): void
    {
        $response = $this->load('/about/diagram.svg');

        $this->assertInstanceOf(FileResponse::class, $response);
        $this->assertSame($this->site->contentPath() . 'about/diagram.svg', $this->fileOf($response));
    }

    public function testFilesOfUnpublishedPagesAreNotServed(): void
    {
        /** @todo */
        $this->markTestSkipped('Not serving files of unpublished pages will be reconsidered for 3.0.');

        // @phpstan-ignore deadCode.unreachable
        $response = $this->load('/draft/secret.svg');

        $this->assertNotInstanceOf(FileResponse::class, $response);
        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    public function testFilesOfNonRoutablePagesAreNotServed(): void
    {
        /** @todo */
        $this->markTestSkipped('Not serving files of non-routable pages will be reconsidered for 3.0.');

        // @phpstan-ignore deadCode.unreachable
        $response = $this->load('/hidden/secret.svg');

        $this->assertNotInstanceOf(FileResponse::class, $response);
        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fileTraversalsProvider(): iterable
    {
        yield 'parent segment' => ['/about/../draft/page.md'];
        yield 'deep parents' => ['/about/../../../../../../../etc/hostname'];
        yield 'parent of the content' => ['/../composer.json'];
        yield 'backslashes' => ['/about/..\draft\page.md'];
        yield 'page content files' => ['/about/page.md'];
    }

    #[DataProvider('fileTraversalsProvider')]
    public function testFilesOutsideThePageDirectoryAreNeverServed(string $route): void
    {
        $response = $this->load($route);

        $this->assertNotInstanceOf(FileResponse::class, $response, 'Served ' . ($response instanceof FileResponse ? $this->fileOf($response) : ''));
    }

    public function testPagesWithACanonicalRouteAreRedirected(): void
    {
        $response = $this->load('/canonical/');

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(ResponseStatus::MovedPermanently, $response->status());
        $this->assertStringEndsWith('/about/', (string) $response->headers()->get('Location'));
    }

    public function testPaginationIsRejectedForPagesThatDoNotAllowIt(): void
    {
        $response = $this->load('/about/', ['paginationPage' => '2']);

        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    public function testTaxonomyRoutesAreRejectedForPagesThatDoNotAllowThem(): void
    {
        $response = $this->load('/about/', ['taxonomy' => 'tags', 'taxonomyTerm' => 'php']);

        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    public function testPaginationIsAcceptedForPagesThatAllowIt(): void
    {
        $response = $this->load('/blog/', ['paginationPage' => '1']);

        $this->assertSame(ResponseStatus::OK, $response->status());
    }

    public function testTemplateControllersCanServeTheErrorPage(): void
    {
        $response = $this->load('/empty-blog/');

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertStringContainsString('This page does not exist', $response->content());
    }

    // Maintenance

    public function testMaintenanceModeServesTheMaintenancePage(): void
    {
        $this->siteSettings['maintenance.enabled'] = true;

        $response = $this->load('/about/');

        $this->assertSame(ResponseStatus::ServiceUnavailable, $response->status());
        $this->assertStringNotContainsString('About content', $response->content());
    }

    public function testMaintenanceModeServesTheConfiguredPageWithoutCachingIt(): void
    {
        $this->siteSettings['maintenance.enabled'] = true;
        $this->siteSettings['maintenance.page'] = '/about/';

        $response = $this->load('/blog/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertStringContainsString('About content', $response->content());
        $this->assertCount(0, $this->cache);
    }

    // Routes

    public function testRouteAliasesAreResolved(): void
    {
        $this->siteSettings['routeAliases'] = ['old-about' => 'about'];

        $this->assertStringContainsString('About content', $this->load('old-about')->content());
    }

    public function testFilesOfTheIndexPageAreServedByTheirName(): void
    {
        FileSystem::write($this->site->contentPath() . '/index/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $response = $this->load('logo.svg');

        $this->assertInstanceOf(FileResponse::class, $response);
        $this->assertSame($this->site->contentPath() . 'index/logo.svg', $this->fileOf($response));
    }

    // Statistics

    public function testVisitsToPublishedPagesAreTracked(): void
    {
        $this->load('/about/');

        $this->assertFileExists($this->statisticsPath . '/visits.json');
    }

    public function testVisitsAreNotTrackedWhenStatisticsAreDisabled(): void
    {
        $this->load('/about/', site: ['statistics' => ['enabled' => false]]);

        $this->assertFileDoesNotExist($this->statisticsPath . '/visits.json');
    }

    public function testVisitsToErrorPagesAreNotTracked(): void
    {
        $this->load('/does-not-exist/');
        $this->load('/draft/');

        $this->assertFileDoesNotExist($this->statisticsPath . '/visits.json');
    }

    public function testVisitsDuringMaintenanceAreNotTracked(): void
    {
        $this->siteSettings['maintenance.enabled'] = true;

        $this->load('/about/');

        $this->assertFileDoesNotExist($this->statisticsPath . '/visits.json');
    }

    // Cache

    public function testCachedPagesAreNotRenderedAgain(): void
    {
        $response = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);
        $second = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame($response->content(), $second->content());
        $this->assertSame(1, $this->renderedPages);
    }

    #[DataProvider('scheduledDateProvider')]
    public function testCacheIsClearedWhenAScheduledDateIsReached(string $dateField, bool $published): void
    {
        $contentPath = (string) $this->site->contentPath();
        FileSystem::createDirectory($contentPath . '/scheduled');
        FileSystem::write($contentPath . '/scheduled/page.md', "---\ntitle: Scheduled\n{$dateField}: '" . date('Y-m-d H:i', time() - 3600) . "'\n---\nScheduled content\n");
        // The content was last changed before the scheduled date
        foreach (FileSystem::listRecursive($contentPath, FileSystem::LIST_ALL) as $item) {
            touch($contentPath . '/' . $item, time() - 7200);
        }
        touch($contentPath, time() - 7200);
        $this->cache->set('other', 'stale');

        $response = $this->load('/scheduled/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame($published, str_contains($response->content(), 'Scheduled content'));
        $this->assertFalse($this->cache->has('other'));
        clearstatcache();
        $this->assertGreaterThan(time() - 60, filemtime($contentPath));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function scheduledDateProvider(): iterable
    {
        yield 'publication' => ['publishDate', true];
        yield 'unpublication' => ['unpublishDate', false];
    }

    public function testCachedPagesAreKeptApartByLanguage(): void
    {
        $this->languages = new Languages(['available' => ['en', 'it'], 'current' => 'it']);
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        // The language prefix is removed from the requested route, so it is the same for both languages
        $this->languages = new Languages(['available' => ['en', 'it'], 'current' => 'en']);
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame(2, $this->renderedPages);
        $this->assertCount(2, $this->cache);
    }

    public function testPagesAreNotCachedWhenCachingIsDisabled(): void
    {
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => false]]]]);
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => false]]]]);

        $this->assertSame(2, $this->renderedPages);
        $this->assertCount(0, $this->cache);
    }

    public function testCachedPagesCarryValidators(): void
    {
        $contentPath = (string) $this->site->contentPath();
        touch($contentPath . '/about/page.md', time() - 7200);
        // The site changed after the page, so it determines the last modified time
        touch($contentPath, $siteTime = time() - 3600);
        clearstatcache();

        $response = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertMatchesRegularExpression('/^"[0-9a-f]{64}"$/', (string) $response->headers()->get('ETag'));
        $this->assertSame(gmdate('D, d M Y H:i:s T', $siteTime), $response->headers()->get('Last-Modified'));
    }

    public function testRequestsWithAQueryStringAreNotCached(): void
    {
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]], query: ['utm_source' => 'newsletter']);
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]], query: ['utm_source' => 'newsletter']);

        $this->assertSame(2, $this->renderedPages);
    }

    public function testPostRequestsAreNotCached(): void
    {
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]], server: ['REQUEST_METHOD' => 'POST']);
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]], server: ['REQUEST_METHOD' => 'POST']);

        $this->assertSame(2, $this->renderedPages);
    }

    public function testPagesAreNotCachedForLoggedInUsers(): void
    {
        $this->loggedInUser = $this->createStub(User::class);

        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame(2, $this->renderedPages);
        $this->assertCount(0, $this->cache);
    }

    public function testCachedPagesAreNotServedToLoggedInUsers(): void
    {
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);
        $this->assertCount(1, $this->cache);

        $this->loggedInUser = $this->createStub(User::class);
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame(2, $this->renderedPages);
    }

    public function testPagesAreCachedWhenNoUserIsLoggedIn(): void
    {
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertCount(1, $this->cache);
    }

    public function testErrorPagesAreNotCached(): void
    {
        $this->load('/does-not-exist/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);
        $this->load('/does-not-exist/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertCount(0, $this->cache);
    }

    public function testErrorPagesServedByTemplateControllersAreNotCached(): void
    {
        $this->load('/empty-blog/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertCount(0, $this->cache);
    }

    public function testDifferentRoutesUseDifferentCacheEntries(): void
    {
        $response = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);
        $home = $this->load('/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertNotSame($response->content(), $home->content());
        $this->assertCount(2, $this->cache);
    }

    public function testCachedPagesAreInvalidatedWhenTheContentChanges(): void
    {
        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);
        $this->assertSame(1, $this->renderedPages);

        $content = (string) $this->site->contentPath();
        FileSystem::write($content . 'about/page.md', "---\ntitle: About us\n---\nUpdated content\n");
        touch($content . 'about/page.md', time() + 10);
        touch($content, time() + 10);

        $response = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame(2, $this->renderedPages);
        $this->assertStringContainsString('Updated content', $response->content());
    }

    public function testPagesCanSetTheirOwnCacheTtl(): void
    {
        FileSystem::createDirectory($this->site->contentPath() . 'timed');
        FileSystem::write($this->site->contentPath() . 'timed/page.md', "---\ntitle: Timed\ncache:\n    ttl: 60\n---\nTimed content\n");

        $this->load('/timed/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $item = $this->cache->getItem(rawurlencode('/timed/'));
        $this->assertInstanceOf(CacheItem::class, $item);
        $this->assertSame(60, $item->expirationTime() - $item->cachedTime());
    }

    public function testDeprecatedCacheEnabledOptionIsStillUsed(): void
    {
        $deprecations = $this->captureDeprecations(function (): void {
            $this->load('/about/', system: ['cache' => ['enabled' => true]]);
            $this->load('/about/', system: ['cache' => ['enabled' => true]]);
        });

        $this->assertContains('The "system.cache.enabled" configuration option is deprecated since Formwork 2.4.0. Use "system.cache.stores.pages.enabled" instead.', $deprecations);
        $this->assertSame(1, $this->renderedPages);
    }

    public function testDeprecatedPageCacheTimeIsStillUsed(): void
    {
        FileSystem::createDirectory($this->site->contentPath() . 'timed');
        FileSystem::write($this->site->contentPath() . 'timed/page.md', "---\ntitle: Timed\ncache:\n    time: 60\n---\nTimed content\n");

        $deprecations = $this->captureDeprecations(fn() => $this->load('/timed/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]));

        $this->assertContains('The "cache.time" page option is deprecated since Formwork 2.4.0. Use "cache.ttl" instead.', $deprecations);
        $item = $this->cache->getItem(rawurlencode('/timed/'));
        $this->assertInstanceOf(CacheItem::class, $item);
        $this->assertSame(60, $item->expirationTime() - $item->cachedTime());
    }

    public function testCorruptedCacheEntriesAreDiscarded(): void
    {
        $this->cache->set(rawurlencode('/about/'), 'not a response');

        $response = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertStringContainsString('About us', $response->content());
    }

    /**
     * @param array<int|string, mixed> $parameters
     * @param array<string, mixed>     $system
     * @param array<string, mixed>     $site
     * @param array<string, mixed>     $query
     * @param array<string, mixed>     $server
     */
    private function load(?string $route, array $parameters = [], array $system = [], array $site = [], array $query = [], array $server = []): Response
    {
        if (array_is_list($parameters) === false && $route === null) {
            $parameters = [];
        }

        $routeParameters = $route === null ? $parameters : ['page' => $route] + $parameters;

        return $this->controller($route ?? '/', $system, $site, $query, $server)->load(new RouteParams($this->unchecked($routeParameters)), $this->statistics);
    }

    /**
     * @param array<string, mixed> $system
     * @param array<string, mixed> $site
     * @param array<string, mixed> $query
     * @param array<string, mixed> $server
     */
    private function controller(string $requested = '/', array $system = [], array $site = [], array $query = [], array $server = []): PageController
    {
        // The current page is fixed once per request, so every controller gets its own site
        $freshSite = $this->siteFromPath((string) $this->site->contentPath());
        if ($this->languages !== null) {
            (new ReflectionProperty(Site::class, 'languages'))->setValue($freshSite, $this->languages);
        }
        foreach ($this->siteSettings as $key => $value) {
            $freshSite->set($key, $value);
        }

        // Templates act on the site being requested, as in a real request
        $templates = [];
        foreach ($freshSite->templates() as $name => $template) {
            $templates[$name] = clone $template;
            (new ReflectionProperty(Template::class, 'site'))->setValue($templates[$name], $freshSite);
            $vars = new ReflectionProperty(Template::class, 'vars');
            $vars->setValue($templates[$name], ['site' => $freshSite] + $vars->getValue($template));
        }
        (new ReflectionProperty(Site::class, 'templates'))->setValue($freshSite, new Templates($templates));

        // `Users::loggedIn()` returns the user (if any) of the test
        $users = $this->createStub(Users::class);
        $users->method('loggedIn')->willReturn($this->loggedInUser);

        $router = $this->createStub(Router::class);
        $router->method('request')->willReturn($requested);
        $router->method('rewrite')->willReturnCallback(static fn(array $params): string => (string) ($params['page'] ?? '/'));
        $router->method('current')->willReturn(null);

        return $this->makeController(
            PageController::class,
            $system,
            $query,
            $server,
            [
                Site::class            => $freshSite,
                Users::class           => $users,
                'cache.pages'          => $this->cache,
                AbstractCache::class   => $this->cache,
                EventDispatcher::class => $this->dispatcher,
                ViewFactory::class     => App::instance()->getService(ViewFactory::class),
            ],
            $router,
            $site,
        );
    }
}
