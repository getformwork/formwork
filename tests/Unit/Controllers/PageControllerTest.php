<?php

namespace Formwork\Tests\Unit\Controllers;

use Formwork\App;
use Formwork\Cache\AbstractCache;
use Formwork\Cache\ArrayCache;
use Formwork\Cache\CacheItem;
use Formwork\Content\ContentTypes;
use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Controllers\PageController;
use Formwork\Events\EventDispatcher;
use Formwork\Http\FileResponse;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Http\Session\Session;
use Formwork\Languages\Languages;
use Formwork\Pages\Events\PageOutputEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\PageResponseCache;
use Formwork\Pages\Pages;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Pages\Status\PageStatusInterface;
use Formwork\Router\RouteParams;
use Formwork\Router\Router;
use Formwork\Site;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\BuildsPages;
use Formwork\Tests\Unit\Pages\Fixtures\PageStatusFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\User;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Formwork\View\ViewFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Throwable;

#[CoversClass(PageController::class)]
#[CoversClass(PageResponseCache::class)]
#[CoversClass(Pages::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageControllerTest extends TestCase
{
    use BuildsControllers;
    use BuildsPages;

    private Pages $pages;

    /**
     * @var array<string, mixed>
     */
    private array $siteSettings = [];

    private ArrayCache $cache;

    private PageResponseCache $pageResponseCache;

    private ?User $loggedInUser = null;

    private ?Languages $languages = null;

    private ?Session $session = null;

    private int $renderedPages = 0;

    private ?Throwable $reportedError = null;

    private EventDispatcher $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pages = $this->pagesFromFiles([
            'index/page.md'                    => "---\ntitle: Home\n---\nHome content\n",
            'about/page.md'                    => "---\ntitle: About us\n---\nAbout content\n",
            'about/diagram.svg'                => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            'draft/page.md'                    => "---\ntitle: Draft\nstatus: draft\n---\nDraft content\n",
            'hidden/page.md'                   => "---\ntitle: Hidden\nroutable: false\n---\nHidden content\n",
            'hidden/shared.svg'                => '<svg xmlns="http://www.w3.org/2000/svg"/>',
            'canonical/page.md'                => "---\ntitle: Canonical\nroutes:\n    canonical: /canonical-route/\n    aliases: [/old-route/, /page/old]\n---\nCanonical content\n",
            'blog/blog.md'                     => "---\ntitle: Blog\n---\nBlog content\n",
            'blog/20240101-first-post/post.md' => "---\ntitle: First post\n---\nPost content\n",
            'empty-blog/blog.md'               => "---\ntitle: Empty blog\n---\nEmpty blog content\n",
            'error/page.md'                    => "---\ntitle: Not found\nroutable: false\nresponseStatus: 404\n---\nThis page does not exist\n",
        ]);

        $this->cache = new ArrayCache();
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

    public function testPagesWithInvalidContentDoNotAffectTheOtherOnes(): void
    {
        FileSystem::createDirectory($this->pages->path() . 'invalid');
        FileSystem::write($this->pages->path() . 'invalid/page.md', "---\ntitle: [\nstatus: draft\n---\n");

        $this->assertSame(ResponseStatus::OK, $this->load('/about/')->status());
        $this->assertSame(ResponseStatus::NotFound, $this->load('/does-not-exist/')->status());

        $this->expectException(InvalidContentException::class);
        $this->load('/invalid/');
    }

    public function testFilesOfPagesWithInvalidContentAreNotFound(): void
    {
        FileSystem::write($this->pages->path() . 'about/page.md', "---\ntitle: [\n---\n");
        FileSystem::write($this->pages->path() . 'index/page.md', "---\ntitle: [\n---\n");

        $this->assertSame(ResponseStatus::NotFound, $this->load('/about/diagram.svg')->status());
        $this->assertSame(ResponseStatus::NotFound, $this->load('/does-not-exist/')->status());
    }

    public function testDirectoriesWithoutAPageAreNotFound(): void
    {
        FileSystem::createDirectory($this->pages->path() . 'shared/page', recursive: true);
        FileSystem::write($this->pages->path() . 'shared/image.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        FileSystem::write($this->pages->path() . 'shared/page/page.md', "---\ntitle: Subpage\n---\n");

        $this->assertSame(ResponseStatus::NotFound, $this->load('/shared/')->status());

        $this->assertInstanceOf(FileResponse::class, $this->load('/shared/image.svg'));
        $this->assertSame(ResponseStatus::OK, $this->load('/shared/page/')->status());
    }

    public function testTheTextOfFilesWithoutAFrontmatterIsShown(): void
    {
        FileSystem::createDirectory($this->pages->path() . 'notes');
        FileSystem::write($this->pages->path() . 'notes/page.md', 'A file without a frontmatter');

        $response = $this->load('/notes/');

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertStringContainsString('A file without a frontmatter', $response->content());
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

    public function testAGenericResponseIsUsedWithoutTheErrorPage(): void
    {
        FileSystem::delete($this->pages->path() . 'error', recursive: true);

        foreach (['/does-not-exist/', '/draft/', '/hidden/', '/about/missing.svg'] as $route) {
            $response = $this->load($route);

            $this->assertSame(ResponseStatus::NotFound, $response->status(), $route);
            $this->assertSame('Generic error', $response->content(), $route);
        }

        $this->assertNull($this->reportedError);
        $this->assertSame(ResponseStatus::OK, $this->load('/about/')->status());
    }

    public function testAGenericResponseIsUsedIfTheErrorPageHasInvalidContent(): void
    {
        FileSystem::write($this->pages->path() . 'error/page.md', "---\ntitle: [\n---\n");

        $response = $this->load('/does-not-exist/');

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertSame('Generic error', $response->content());
        $this->assertInstanceOf(InvalidContentException::class, $this->reportedError);
    }

    public function testFilesOfAPageAreServedByTheirRoute(): void
    {
        $response = $this->load('/about/diagram.svg');

        $this->assertInstanceOf(FileResponse::class, $response);
        $this->assertSame($this->pages->path() . 'about/diagram.svg', $this->fileOf($response));
    }

    #[DataProvider('unpublishedPagesProvider')]
    public function testFilesOfUnpublishedPagesAreServedOnlyToLoggedInUsers(string $frontmatter): void
    {
        FileSystem::createDirectory($this->pages->path() . 'unpublished');
        FileSystem::write($this->pages->path() . 'unpublished/page.md', "---\ntitle: Unpublished\n{$frontmatter}\n---\n");
        FileSystem::write($this->pages->path() . 'unpublished/secret.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $response = $this->load('/unpublished/secret.svg');

        $this->assertNotInstanceOf(FileResponse::class, $response);
        $this->assertSame(ResponseStatus::NotFound, $response->status());

        $this->loggedInUser = $this->createStub(User::class);

        $this->assertInstanceOf(FileResponse::class, $this->load('/unpublished/secret.svg'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unpublishedPagesProvider(): iterable
    {
        yield 'draft' => ['status: draft'];
        yield 'not published yet' => ["publishDate: '2999-01-01'"];
        yield 'not published anymore' => ["unpublishDate: '2001-01-01'"];
    }

    public function testFilesOfNonRoutablePagesAreServed(): void
    {
        $this->assertSame(ResponseStatus::NotFound, $this->load('/hidden/')->status());
        $this->assertInstanceOf(FileResponse::class, $this->load('/hidden/shared.svg'));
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
        foreach (['/canonical/', 'canonical', '/old-route/', 'page/old'] as $route) {
            $response = $this->load($route);

            $this->assertInstanceOf(RedirectResponse::class, $response);
            $this->assertSame(ResponseStatus::MovedPermanently, $response->status());
            $this->assertStringEndsWith('/canonical-route/', (string) $response->headers()->get('Location'));
        }
    }

    public function testRedirectsToTheCanonicalRouteKeepTheQuery(): void
    {
        $response = $this->load('/old-route/', server: ['REQUEST_URI' => '/old-route/?source=newsletter&page=2']);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringEndsWith('/canonical-route/?source=newsletter&page=2', (string) $response->headers()->get('Location'));
    }

    public function testPagesRespondToTheirCanonicalRoute(): void
    {
        FileSystem::write($this->pages->path() . 'canonical/image.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        foreach (['/canonical-route/', 'canonical-route'] as $route) {
            $this->assertStringContainsString('Canonical content', $this->load($route)->content());
        }

        $this->assertInstanceOf(FileResponse::class, $this->load('canonical-route/image.svg'));
        $this->assertInstanceOf(FileResponse::class, $this->load('canonical/image.svg'));
    }

    public function testAliasesOfPagesWithoutACanonicalRouteRedirectToTheirOwn(): void
    {
        FileSystem::write($this->pages->path() . 'about/page.md', "---\ntitle: About us\nroutes:\n    aliases: [/company/]\n---\n");

        $response = $this->load('/company/');

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringEndsWith('/about/', (string) $response->headers()->get('Location'));
    }

    public function testRedirectsDoNotRevealUnpublishedPages(): void
    {
        FileSystem::write($this->pages->path() . 'draft/page.md', "---\ntitle: Draft\nstatus: draft\nroutes:\n    canonical: /secret-route/\n    aliases: [/old-draft/]\n---\n");

        foreach (['/draft/', '/old-draft/', '/secret-route/'] as $route) {
            $this->assertSame(ResponseStatus::NotFound, $this->load($route)->status());
        }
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

        FileSystem::delete($this->pages->path() . 'error', recursive: true);

        $response = $this->load('/empty-blog/');

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertSame('Generic error', $response->content());
    }

    public function testTemplateControllersCanReturnAResponse(): void
    {
        FileSystem::write($this->pages->path() . 'blog/blog.md', "---\ntitle: Blog\nredirectTo: /about/\n---\n");

        $response = $this->load('/blog/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/about/', $response->headers()->get('Location'));
        $this->assertCount(0, $this->cache);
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

        $this->assertSame(ResponseStatus::ServiceUnavailable, $response->status());
        $this->assertStringContainsString('About content', $response->content());
        $this->assertCount(0, $this->cache);
    }

    public function testUnpublishedMaintenancePagesAreNotRevealed(): void
    {
        $this->siteSettings['maintenance.enabled'] = true;
        $this->siteSettings['maintenance.page'] = '/draft/';

        $response = $this->load('/about/');

        $this->assertSame(ResponseStatus::ServiceUnavailable, $response->status());
        $this->assertStringNotContainsString('Draft content', $response->content());
    }

    public function testCachedPagesAreNotServedDuringMaintenance(): void
    {
        $system = ['cache' => ['stores' => ['pages' => ['enabled' => true]]]];
        $this->load('/about/', system: $system);
        $this->siteSettings['maintenance.enabled'] = true;

        $this->assertSame(ResponseStatus::ServiceUnavailable, $this->load('/about/', system: $system)->status());
    }

    // Routes

    public function testFilesOfTheIndexPageAreServedByTheirName(): void
    {
        FileSystem::write($this->pages->path() . '/index/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $response = $this->load('logo.svg');

        $this->assertInstanceOf(FileResponse::class, $response);
        $this->assertSame($this->pages->path() . 'index/logo.svg', $this->fileOf($response));
    }

    // Cache

    public function testCachedPagesAreNotRenderedAgain(): void
    {
        $response = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);
        $second = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame($response->content(), $second->content());
        $this->assertSame(1, $this->renderedPages);
    }

    public function testAddedStatusesDecideWhoCanOpenThePage(): void
    {
        FileSystem::createDirectory($this->pages->path() . 'reserved');
        FileSystem::write($this->pages->path() . 'reserved/page.md', "---\ntitle: Reserved\nstatus: reserved\n---\nReserved content\n");

        // Without the status, e.g. if the plugin has been removed, the page is not displayed
        $this->assertSame(ResponseStatus::NotFound, $this->load('/reserved/')->status());

        $this->addStatus(new PageStatusFixture('reserved', respond: static fn(): Response => new Response('Password?', ResponseStatus::Forbidden)));
        $this->assertSame('Password?', $this->load('/reserved/')->content());

        $this->addStatus(new PageStatusFixture('reserved', respond: static fn() => throw new PageNotFoundException('Not allowed')));
        $response = $this->load('/reserved/');
        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertStringNotContainsString('Reserved content', $response->content());

        // The page can be visited even if it is not in the lists of published pages
        $this->addStatus(new PageStatusFixture('reserved', isPublished: false));
        $this->assertStringContainsString('Reserved content', $this->load('/reserved/')->content());
    }

    public function testAddedStatusesDecideWhoCanOpenTheFilesOfThePage(): void
    {
        $pagePath = $this->pages->path() . 'reserved';
        FileSystem::createDirectory($pagePath);
        FileSystem::write($pagePath . '/page.md', "---\ntitle: Reserved\nstatus: reserved\nroutes:\n    canonical: /reserved-route/\n---\n");
        FileSystem::write($pagePath . '/secret.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        foreach (['/reserved/secret.svg', '/reserved-route/secret.svg'] as $route) {
            // Without the status, e.g. if the plugin has been removed, the files are not served
            TestApplication::replaceService(PageStatuses::class, new PageStatuses(App::instance()->config()));
            $this->assertSame(ResponseStatus::NotFound, $this->load($route)->status());

            $this->addStatus(new PageStatusFixture('reserved', respond: static fn(): Response => new Response('Password?', ResponseStatus::Forbidden)));
            $this->assertSame('Password?', $this->load($route)->content());

            $this->addStatus(new PageStatusFixture('reserved', respond: static fn() => throw new PageNotFoundException('Not allowed')));
            $this->assertSame(ResponseStatus::NotFound, $this->load($route)->status());

            $this->addStatus(new PageStatusFixture('reserved'));
            $this->assertInstanceOf(FileResponse::class, $this->load($route));
        }

        // The files of the other published pages are still served
        $this->assertInstanceOf(FileResponse::class, $this->load('/about/diagram.svg'));
    }

    public function testAddedStatusesDecideWhetherPagesAreCached(): void
    {
        FileSystem::createDirectory($this->pages->path() . 'reserved');
        FileSystem::write($this->pages->path() . 'reserved/page.md', "---\ntitle: Reserved\nstatus: reserved\n---\nReserved content\n");
        $system = ['cache' => ['stores' => ['pages' => ['enabled' => true]]]];

        $this->addStatus(new PageStatusFixture('reserved', isCacheable: false));
        $this->load('/reserved/', system: $system);
        $this->assertCount(0, $this->cache);

        $this->addStatus(new PageStatusFixture('reserved', isCacheable: true));
        $this->load('/reserved/', system: $system);
        $this->assertCount(1, $this->cache);

        // What a status responds by itself is not cached
        $this->cache->clear();
        $this->addStatus(new PageStatusFixture('reserved', isCacheable: true, respond: static fn(): Response => new Response('Password?')));
        $this->assertSame('Password?', $this->load('/reserved/', system: $system)->content());
        $this->assertCount(0, $this->cache);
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

    public function testCachedPagesAreKeptApartByHost(): void
    {
        foreach (['example.test', 'www.example.test'] as $host) {
            $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]], server: ['SERVER_NAME' => $host]);
        }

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
        $contentPath = $this->pages->path();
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

    public function testPagesUsingTheSessionAreNotCached(): void
    {
        $isStarted = false;
        $this->session = $this->createStub(Session::class);
        $this->session->method('isStarted')->willReturnCallback(static function () use (&$isStarted): bool {
            return $isStarted;
        });

        // The session is started while the page is rendered, as it happens when a form gets its CSRF token
        $this->dispatcher->on('pageOutput', static function () use (&$isStarted): void {
            $isStarted = true;
        });

        $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame(1, $this->renderedPages);
        $this->assertCount(0, $this->cache);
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

        $content = $this->pages->path();
        FileSystem::write($content . 'about/page.md', "---\ntitle: About us\n---\nUpdated content\n");
        touch($content . 'about/page.md', time() + 10);
        touch($content, time() + 10);

        $response = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertSame(2, $this->renderedPages);
        $this->assertStringContainsString('Updated content', $response->content());
    }

    public function testChangesAreDetectedWithTheChosenMethod(): void
    {
        $file = $this->pages->path() . 'about/page.md';

        // Pages are rendered again after a change in a file only if all the files are checked, which is the default
        foreach (['files' => 2, 'directory' => 1] as $check => $renderedPages) {
            $this->cache->clear();
            $this->renderedPages = 0;
            touch($file);

            $system = ['cache' => ['stores' => ['pages' => ['enabled' => true, ...($check === 'directory' ? ['check' => $check] : [])]]]];
            $this->load('/about/', system: $system);
            touch($file, time() + 10);
            clearstatcache();
            $this->load('/about/', system: $system);

            $this->assertSame($renderedPages, $this->renderedPages, $check);
        }

        // Changes made with Formwork update the date of the directory
        touch($this->pages->path(), time() + 10);
        clearstatcache();
        $this->load('/about/', system: $system);
        $this->assertSame(2, $this->renderedPages);
    }

    public function testCachedPagesAreInvalidatedWhenTheTemplatesOrTheSchemesChange(): void
    {
        $templates = TESTS_TMP_PATH . '/templates';
        $schemes = TESTS_TMP_PATH . '/schemes';
        FileSystem::copyDirectory(App::instance()->config()->getString('system.templates.path'), $templates);
        FileSystem::createDirectory($schemes);
        FileSystem::write($schemes . '/page.yaml', '');

        $system = [
            'cache'     => ['stores' => ['pages' => ['enabled' => true]]],
            'templates' => ['path' => $templates],
            'schemes'   => ['paths' => ['site' => $schemes]],
        ];

        foreach ([$templates . '/page.php', $schemes . '/page.yaml'] as $file) {
            $this->cache->clear();
            $this->renderedPages = 0;

            $this->load('/about/', system: $system);
            $this->load('/about/', system: $system);
            $this->assertSame(1, $this->renderedPages, $file);

            touch($file, time() + 10);
            clearstatcache();
            $this->load('/about/', system: $system);
            $this->assertSame(2, $this->renderedPages, $file);

            touch($file);
        }
    }

    public function testTheNextScheduledChangeIsRememberedWhenOnlyTheDirectoryIsChecked(): void
    {
        $system = ['cache' => ['stores' => ['pages' => ['enabled' => true, 'ttl' => 604800, 'check' => 'directory']]]];
        $time = strtotime(date('Y-m-d H:i', time() + 7200)) ?: 0;
        $file = $this->pages->path() . 'scheduled/page.md';
        $expirationTime = fn(string $route): ?int => $this->cache->getItem(rawurlencode("http://example.test{$route}"))?->expirationTime();

        FileSystem::createDirectory(dirname($file));
        FileSystem::write($file, "---\ntitle: Scheduled\nstatus: scheduled\nunpublishDate: '" . date('Y-m-d H:i', $time) . "'\n---\n");
        touch($this->pages->path());

        $this->load('/about/', system: $system);
        $this->assertEqualsWithDelta($time, $expirationTime('/about/'), 2);

        // Pages are not read again until the date of the directory changes
        FileSystem::write($file, "---\ntitle: Scheduled\n---\n");
        $this->load('/', system: $system);
        $this->assertEqualsWithDelta($time, $expirationTime('/'), 2);

        touch($this->pages->path(), time() + 10);
        clearstatcache();
        $this->load('/', system: $system);
        $this->assertEqualsWithDelta(time() + 604800, $expirationTime('/'), 2);
    }

    public function testPagesCanSetTheirOwnCacheTtl(): void
    {
        FileSystem::createDirectory($this->pages->path() . 'timed');
        FileSystem::write($this->pages->path() . 'timed/page.md', "---\ntitle: Timed\ncache:\n    ttl: 60\n---\nTimed content\n");

        $this->load('/timed/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $item = $this->cache->getItem(rawurlencode('http://example.test/timed/'));
        $this->assertInstanceOf(CacheItem::class, $item);
        $this->assertSame(60, $item->expirationTime() - $item->cachedTime());
    }

    public function testPagesAreCachedUntilAScheduledPageChanges(): void
    {
        $system = ['cache' => ['stores' => ['pages' => ['enabled' => true, 'ttl' => 604800]]]];
        $time = strtotime(date('Y-m-d H:i', time() + 7200)) ?: 0;
        FileSystem::createDirectory($this->pages->path() . 'scheduled');

        foreach (['publishDate' => $time + 1, 'unpublishDate' => $time] as $dateField => $expirationTime) {
            FileSystem::write($this->pages->path() . 'scheduled/page.md', "---\ntitle: Scheduled\nstatus: scheduled\n{$dateField}: '" . date('Y-m-d H:i', $time) . "'\n---\n");
            $this->cache->clear();

            // Other pages may list the scheduled one
            $this->load('/about/', system: $system);

            $this->assertEqualsWithDelta($expirationTime, $this->cache->getItem(rawurlencode('http://example.test/about/'))?->expirationTime(), 2);
        }

        // Dates already passed have no effect
        FileSystem::write($this->pages->path() . 'scheduled/page.md', "---\ntitle: Scheduled\nstatus: scheduled\npublishDate: '2020-01-01 00:00'\n---\n");
        $this->cache->clear();
        $this->load('/about/', system: $system);
        $this->assertEqualsWithDelta(time() + 604800, $this->cache->getItem(rawurlencode('http://example.test/about/'))?->expirationTime(), 2);
    }

    public function testCorruptedCacheEntriesAreDiscarded(): void
    {
        $this->cache->set(rawurlencode('http://example.test/about/'), 'not a response');

        $response = $this->load('/about/', system: ['cache' => ['stores' => ['pages' => ['enabled' => true]]]]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertStringContainsString('About us', $response->content());
    }

    private function addStatus(PageStatusInterface $pageStatus): void
    {
        $pageStatuses = new PageStatuses(App::instance()->config());
        $pageStatuses->add($pageStatus);
        TestApplication::replaceService(PageStatuses::class, $pageStatuses);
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

        $controller = $this->controller($route ?? '/', $system, $site, $query, $server + ['SERVER_NAME' => 'example.test']);

        // Cached pages are served by a filter before their route is matched
        return $this->pageResponseCache->get() ?? $controller->load(new RouteParams($this->unchecked($routeParameters)));
    }

    /**
     * @param array<string, mixed> $system
     * @param array<string, mixed> $site
     * @param array<string, mixed> $query
     * @param array<string, mixed> $server
     */
    private function controller(string $requested = '/', array $system = [], array $site = [], array $query = [], array $server = []): PageController
    {
        // The current page is fixed once per request
        TestApplication::resetCurrentPage();

        if ($this->languages !== null) {
            TestApplication::replaceService(Languages::class, $this->languages);
        }

        $freshSite = new Site(App::instance()->config()->getArray('site'), App::instance()->config());
        foreach ($this->siteSettings as $key => $value) {
            $freshSite->set($key, $value);
        }

        TestApplication::replaceService(Site::class, $freshSite);

        // Pages are found also by the templates and by the fields of the site
        $pages = $this->pagesFromPath($this->pages->path());
        TestApplication::replacePages($pages);

        // `Users::current()` returns the user (if any) of the test
        $users = $this->createStub(Users::class);
        $users->method('current')->willReturn($this->loggedInUser);
        TestApplication::replaceService(Users::class, $users);

        $router = $this->createStub(Router::class);
        $router->method('requestPath')->willReturn($requested);
        $router->method('rewrite')->willReturnCallback(static fn(array $params): string => (string) ($params['page'] ?? '/'));
        $router->method('current')->willReturn(null);

        $errorsController = $this->createStub(ErrorsControllerInterface::class);
        $errorsController->method('error')->willReturnCallback(function (ResponseStatus $responseStatus, ?Throwable $throwable = null): Response {
            $this->reportedError = $throwable;
            return new Response('Generic error', $responseStatus);
        });

        $services = [
            Site::class                      => $freshSite,
            Pages::class                     => $pages,
            PageStatuses::class              => App::instance()->getService(PageStatuses::class),
            ContentTypes::class              => App::instance()->contentTypes(),
            Languages::class                 => App::instance()->getService(Languages::class),
            Users::class                     => $users,
            'cache.pages'                    => $this->cache,
            AbstractCache::class             => $this->cache,
            EventDispatcher::class           => $this->dispatcher,
            ViewFactory::class               => App::instance()->getService(ViewFactory::class),
            ErrorsControllerInterface::class => $errorsController,
        ];

        $this->pageResponseCache = $this->makeController(PageResponseCache::class, $system, $query, $server, $services, $router, $site);

        if ($this->session !== null) {
            $request = new ReflectionProperty(PageResponseCache::class, 'request')->getValue($this->pageResponseCache);
            new ReflectionProperty(Request::class, 'session')->setValue($request, $this->session);
        }

        return $this->makeController(PageController::class, $system, $query, $server, [...$services, PageResponseCache::class => $this->pageResponseCache], $router, $site);
    }
}
