<?php

namespace Formwork\Tests\Unit\Panel;

use Formwork\App;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Panel\Controllers\PagesController;
use Formwork\Parsers\Json;
use Formwork\Router\Router;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\User;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Requests to the whole application: routes, filters, permissions, controllers and views together
 */
#[CoversNothing]
#[UsesApplication]
#[UsesTempDirectory]
final class PanelRoutesTest extends TestCase
{
    use BuildsPanelClient;

    protected function setUp(): void
    {
        parent::setUp();

        // Panel assets are built from the sources and not versioned, and pages cannot be rendered without them
        foreach (['css/panel.min.css', 'js/app.min.js'] as $asset) {
            if (!is_file(TestInstallation::systemPath() . '/panel/assets/' . $asset)) {
                $this->markTestSkipped('The assets of the Panel are not built.');
            }
        }

        $this->createAccount('user');
        $this->createAccount('another-user', 'editor');
        $this->createAccount('third-user', 'user');
    }

    /**
     * @param array<string, mixed> $expected `status`, and the `to` location or the `title` of the page
     */
    #[DataProvider('routeProvider')]
    public function testRoutesRespondAsExpected(?string $user, string $method, string $uri, array $expected): void
    {
        if ($user !== null) {
            $this->logIn($user);
        }

        $this->assertSame($expected, array_replace($expected, array_intersect_key($this->describe($this->send($method, $uri)), $expected)));
    }

    /**
     * @return iterable<string, array{?string, string, string, array<string, mixed>}>
     */
    public static function routeProvider(): iterable
    {
        yield 'anonymous visitors are sent to the login' => [null, 'GET', '/panel/pages/', ['status' => 302, 'to' => '/panel/login/']];
        yield 'the login page is public' => [null, 'GET', '/panel/login/', ['status' => 200, 'title' => 'Login | Formwork']];
        yield 'the panel index redirects to the dashboard' => ['user', 'GET', '/panel/', ['status' => 302, 'to' => '/panel/dashboard/']];
        yield 'the dashboard' => ['user', 'GET', '/panel/dashboard/', ['status' => 200, 'title' => 'Dashboard | Formwork']];
        yield 'the pages redirect to the tree' => ['user', 'GET', '/panel/pages/', ['status' => 302, 'to' => '/panel/pages/tree/']];
        yield 'the users' => ['user', 'GET', '/panel/users/', ['status' => 200, 'title' => 'Users | Formwork']];
        yield 'the profile of another user' => ['user', 'GET', '/panel/users/another-user/profile/', ['status' => 200, 'title' => 'another-user user profile | Formwork']];
        yield 'editors can open their own profile' => ['another-user', 'GET', '/panel/users/another-user/profile/', ['status' => 200]];
        yield 'logged in users are sent away from the login' => ['user', 'GET', '/panel/login/', ['status' => 302, 'to' => '/panel/']];
        yield 'unknown pages' => ['user', 'GET', '/panel/nope/', ['status' => 404]];
        yield 'editors can open the dashboard' => ['another-user', 'GET', '/panel/dashboard/', ['status' => 200]];
        yield 'users without panel access cannot open the dashboard' => ['third-user', 'GET', '/panel/dashboard/', ['status' => 403]];
        yield 'editors cannot open the site options' => ['another-user', 'GET', '/panel/options/site/', ['status' => 403]];
        yield 'editors cannot open the system options' => ['another-user', 'GET', '/panel/options/system/', ['status' => 403]];
        yield 'the tools redirect to the first one' => ['user', 'GET', '/panel/tools/', ['status' => 302, 'to' => '/panel/tools/backups/']];
        yield 'editors cannot open the tools' => ['another-user', 'GET', '/panel/tools/', ['status' => 403]];
        yield 'editors cannot open the backups' => ['another-user', 'GET', '/panel/tools/backups/', ['status' => 403]];
        yield 'editors cannot open the updates' => ['another-user', 'GET', '/panel/tools/updates/', ['status' => 403]];
        yield 'the logs of the default channel' => ['user', 'GET', '/panel/tools/logs/', ['status' => 200, 'title' => 'Logs | Formwork']];
        yield 'the logs of a channel' => ['user', 'GET', '/panel/tools/logs/default/', ['status' => 200, 'title' => 'Logs | Formwork']];
        yield 'the logs of an unknown channel redirect to the default one' => ['user', 'GET', '/panel/tools/logs/missing/', ['status' => 302, 'to' => '/panel/tools/logs/default/']];
        yield 'editors cannot open the logs' => ['another-user', 'GET', '/panel/tools/logs/', ['status' => 403]];
    }

    public function testWrongPasswordsDoNotLogIn(): void
    {
        $this->assertSame(200, $this->logIn('user', 'wrong')->status()->code());
        $this->assertSame('/panel/login/', $this->describe($this->send('GET', '/panel/dashboard/'))['to'] ?? null);
    }

    public function testLoggingOutEndsTheSession(): void
    {
        $this->assertSame('/panel/', $this->describe($this->logIn('user'))['to'] ?? null);
        $this->assertSame(200, $this->send('GET', '/panel/dashboard/')->status()->code());

        $this->send('GET', '/panel/logout/');

        $this->assertSame('/panel/login/', $this->describe($this->send('GET', '/panel/dashboard/'))['to'] ?? null);
    }

    public function testRequestsWithoutAValidTokenEndTheSession(): void
    {
        $this->logIn('user');

        $this->assertSame('/panel/login/', $this->describe($this->send('POST', '/panel/users/another-user/delete/', ['csrf-token' => 'wrong']))['to'] ?? null);
        $this->assertSame('/panel/login/', $this->describe($this->send('GET', '/panel/dashboard/'))['to'] ?? null);
        $this->assertInstanceOf(User::class, App::instance()->users()->find('another-user'));
    }

    public function testUsersAreCreatedEditedAndDeleted(): void
    {
        $this->logIn('user');

        $this->submit('/panel/users/new/', ['newUserModal' => ['fullname' => 'New User', 'username' => 'newuser', 'password' => 'a-long-password', 'email' => 'new@example.test', 'language' => 'en', 'role' => 'editor']]);
        $this->assertSame('New User', App::instance()->users()->find('newuser')?->fullname());

        $this->submit('/panel/users/newuser/profile/', ['fullname' => 'Changed User', 'email' => 'new@example.test', 'language' => 'en', 'role' => 'admin', 'colorScheme' => 'dark']);
        $user = App::instance()->users()->all()->get('newuser');
        $this->assertSame(['Changed User', 'admin'], [$user?->fullname(), $user?->role()->id()]);

        $this->submit('/panel/users/newuser/delete/', []);
        $this->assertNull(App::instance()->users()->find('newuser'));
    }

    public function testTheStatusOfThePagesIsDisplayedAndCanBeChanged(): void
    {
        $path = App::instance()->config()->getString('system.pages.path') . '/statuses';
        $statuses = ['a' => 'draft', 'b' => 'published', 'c' => "scheduled\npublishDate: '2099-01-02'", 'd' => 'removed-plugin'];

        foreach ($statuses as $slug => $status) {
            FileSystem::createDirectory("{$path}/{$slug}", recursive: true);
            FileSystem::write("{$path}/{$slug}/page.md", "---\ntitle: Page\nstatus: {$status}\n---\n");
        }

        FileSystem::write("{$path}/page.md", "---\ntitle: Statuses\nstatus: published\n---\n");

        FileSystem::write("{$path}/d/file.svg", '<svg xmlns="http://www.w3.org/2000/svg"/>');

        try {
            $this->assertSame(404, $this->send('GET', '/statuses/d/file.svg')->status()->code());

            $this->logIn('user');

            // The panel displays also the files that visitors cannot open
            $this->assertSame(200, $this->send('GET', '/statuses/d/file.svg')->status()->code());

            $tree = $this->send('GET', '/panel/pages/tree/')->content();
            $this->assertStringContainsString('page-status-not-published" title="Draft"', $tree);
            $this->assertStringContainsString('page-status-published" title="Published"', $tree);
            $this->assertMatchesRegularExpression('/page-status-scheduled" title="Scheduled, Publish date: [^"]*2099/', $tree);
            $this->assertStringContainsString('page-status-not-published" title="Unknown status"', $tree);

            $editor = $this->send('GET', '/panel/pages/statuses/a/edit/')->content();
            $this->assertMatchesRegularExpression('/<option value="draft" selected[^>]*>Draft</', $editor);
            $this->assertMatchesRegularExpression('/<option value="scheduled"[^>]*>Scheduled</', $editor);

            $this->submit('/panel/pages/statuses/a/edit/', ['title' => 'Page', 'slug' => 'a', 'parent' => '/statuses/', 'template' => 'page', 'status' => 'published']);
            $this->assertStringContainsString("status: published\n", FileSystem::read(glob("{$path}/{,*-}a/page.md", GLOB_BRACE)[0] ?? ''));
        } finally {
            FileSystem::delete($path, recursive: true);
        }
    }

    public function testVisitsToThePanelAreNotTracked(): void
    {
        $response = $this->send('GET', '/panel/login/', server: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0']);

        $this->assertSame(200, $response->status()->code());
        $this->assertFileDoesNotExist(App::instance()->config()->getString('site.statistics.path') . '/visits.json');
    }

    public function testTooLargeRequestsAreRejected(): void
    {
        $this->logIn('user');

        $server = ['CONTENT_LENGTH' => (string) PHP_INT_MAX];

        // Scripts would follow a redirect without finding a route, showing its error instead of the actual one
        $response = $this->send('POST', '/panel/pages/index/edit/', script: true, server: $server);

        $this->assertSame(413, $response->status()->code());
        $this->assertSame('The HTTP POST request exceeds the maximum allowed size', Json::parse($response->content())['message']);

        $response = $this->send('POST', '/panel/pages/index/edit/', server: $server);

        $this->assertSame(['status' => 302, 'to' => '/panel/dashboard/'], $this->describe($response));
    }

    #[DataProvider('pageEditorPostProvider')]
    public function testPageEditorPostsReachTheirActions(string $uri, bool $script, string $action): void
    {
        $router = new Router(new Container(), new Request(server: [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI'    => $uri,
            'SERVER_NAME'    => 'example.test',
            ...($script ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : []),
        ]), new EventDispatcher());

        $router->loadFromFile(TestInstallation::systemPath() . '/panel/config/routes/routes.php', prefix: '/panel');

        // Only the matched route matters: filters need the services of the panel and actions are replaced
        foreach ($router->filters()->toArray() as $filter) {
            $router->filters()->remove($filter->getName());
        }

        foreach ($router->routes() as $route) {
            $routeAction = $route->getAction();
            $route->action(static fn(): Response => new Response(is_string($routeAction) ? $routeAction : $route->getName()));
        }

        $this->assertSame(PagesController::class . "@{$action}", $router->dispatch()->content());
    }

    /**
     * Files are uploaded with script requests to the URI of the editor, which saves the page with the other requests
     *
     * @return iterable<string, array{string, bool, string}>
     */
    public static function pageEditorPostProvider(): iterable
    {
        yield 'uploads to pages' => ['/panel/pages/about/edit/', true, 'upload'];
        yield 'uploads to pages in a language' => ['/panel/pages/about/edit/language/it/', true, 'upload'];
        yield 'uploads to child pages' => ['/panel/pages/blog/first/edit/', true, 'upload'];
        yield 'uploads to child pages in a language' => ['/panel/pages/blog/first/edit/language/it/', true, 'upload'];
        yield 'saving pages' => ['/panel/pages/about/edit/', false, 'edit'];
        yield 'saving pages in a language' => ['/panel/pages/about/edit/language/it/', false, 'edit'];
    }

    /**
     * Submit a form with the token of the page of the users
     *
     * @param array<string, mixed> $input
     */
    private function submit(string $uri, array $input): void
    {
        preg_match('/name="csrf-token" (?:value|content)="([^"]+)"/', $this->send('GET', '/panel/users/')->content(), $matches);

        $this->assertSame(302, $this->send('POST', $uri, [...$input, 'csrf-token' => $matches[1] ?? ''])->status()->code());
    }

    /**
     * @return array{status: int, to?: string, title?: string}
     */
    private function describe(Response $response): array
    {
        $description = ['status' => $response->status()->code()];

        if (($location = $response->headers()->get('Location')) !== null) {
            $description['to'] = $location;
        }

        if (preg_match('~<title>([^<]*)</title>~', $response->content(), $matches) === 1) {
            $description['title'] = html_entity_decode($matches[1]);
        }

        return $description;
    }
}
