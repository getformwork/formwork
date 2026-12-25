<?php

namespace Formwork\Tests\Unit\Panel;

use Formwork\Cms\App;
use Formwork\Config\Config;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Panel\AccessGuard;
use Formwork\Panel\PendingLogin;
use Formwork\Parsers\Php;
use Formwork\Router\Events\RouteActionResolvedEvent;
use Formwork\Router\Route;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Tests\Unit\Panel\Fixtures\PanelRequestFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\Attributes\Permission;
use Formwork\Users\User;
use Formwork\Users\UserFactory;
use Formwork\Users\Users;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use UnexpectedValueException;

/**
 * The route gatekeeper of the panel decides who can reach which panel route, so it is exercised on every route the panel defines
 */
#[CoversClass(AccessGuard::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class AccessGuardTest extends TestCase
{
    private const string PANEL_ROOT = '/panel/';

    /**
     * Routes reachable by anyone while there are users and nobody is logged in
     */
    private const array PUBLIC_ROUTES = ['panel.login', 'panel.logout', 'panel.assets'];

    /**
     * Routes reachable by anyone from the local machine while there are no users
     */
    private const array SETUP_ROUTES = ['panel.register', 'panel.assets'];

    /**
     * Routes whose action requires no permission: they are the ones to log in or set up the panel, serve public files or
     * errors, or check the permission themselves
     */
    private const array ACTIONS_WITHOUT_PERMISSION = ['panel.login', 'panel.logout', 'panel.register', 'panel.assets', 'panel.errors.notFound'];

    /**
     * Steps of the pending login given to the gatekeeper
     *
     * @var list<string>
     */
    private array $pendingSteps = [];

    /**
     * Request whose session holds the pending login
     */
    private ?Request $pendingRequest = null;

    protected function tearDown(): void
    {
        // PHP supports only one active session per process
        if ($this->pendingRequest?->session()->isStarted()) {
            $this->pendingRequest->session()->save();
        }

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function panelRoutesProvider(): iterable
    {
        /** @var array{routes: array<string, array{path: string}>} $data */
        $data = Php::parseFile(TestInstallation::rootPath() . '/panel/config/routes/routes.php');

        foreach ($data['routes'] as $name => $route) {
            yield $name => [$name, $route['path']];
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function panelActionProvider(): iterable
    {
        /** @var array{routes: array<string, array{action?: mixed}>} $data */
        $data = Php::parseFile(TestInstallation::rootPath() . '/panel/config/routes/routes.php');

        foreach ($data['routes'] as $name => $route) {
            if (is_string($route['action'] ?? null) && str_contains($route['action'], '@')) {
                yield $name => [$name, $route['action']];
            }
        }
    }

    #[DataProvider('panelActionProvider')]
    public function testEveryPanelActionDeclaresItsPermission(string $name, string $action): void
    {
        [$class, $method] = explode('@', $action);

        $attributes = new ReflectionMethod($class, $method)->getAttributes(Permission::class);

        if (in_array($name, self::ACTIONS_WITHOUT_PERMISSION, true)) {
            $this->assertSame([], $attributes, sprintf('Route "%s" is listed as not requiring a permission', $name));
            return;
        }

        $this->assertCount(1, $attributes, sprintf('The action of route "%s" must declare the permission it requires', $name));
    }

    #[DataProvider('panelRoutesProvider')]
    public function testEveryPanelRouteIsRedirectedAwayFromRemoteClientsWhenThereAreNoUsers(string $name, string $path): void
    {
        $response = $this->gate($name, $path, users: [], localhost: false);

        $this->assertInstanceOf(RedirectResponse::class, $response, sprintf('Route "%s" must not be reachable before the first user exists', $name));
        $this->assertSame((string) parse_url(App::instance()->uri()->path('/'), PHP_URL_PATH), $this->path($response));
    }

    #[DataProvider('panelRoutesProvider')]
    public function testOnlySetupRoutesAreReachableFromLocalhostWhenThereAreNoUsers(string $name, string $path): void
    {
        $response = $this->gate($name, $path, users: [], localhost: true);

        if (in_array($name, self::SETUP_ROUTES, true)) {
            $this->assertNull($response, sprintf('Route "%s" is part of the first user setup', $name));
            return;
        }

        $this->assertInstanceOf(RedirectResponse::class, $response, sprintf('Route "%s" must not be reachable before the first user exists', $name));
        $this->assertStringEndsWith('/register/', $this->path($response));
    }

    #[DataProvider('panelRoutesProvider')]
    public function testOnlyAuthenticationRoutesAreReachableWithoutLoggingIn(string $name, string $path): void
    {
        try {
            $response = $this->gate($name, $path, users: ['user'], localhost: false);
        } catch (UnexpectedValueException) {
            // Resolving the route to come back to after login needs a real panel request
            $this->assertNotContains($name, self::PUBLIC_ROUTES);
            return;
        }

        if (in_array($name, self::PUBLIC_ROUTES, true)) {
            $this->assertNull($response, sprintf('Route "%s" must be reachable to log in', $name));
            return;
        }

        $this->assertInstanceOf(RedirectResponse::class, $response, sprintf('Route "%s" must require a logged in user', $name));
        $this->assertStringEndsWith('/login/', $this->path($response));
    }

    #[DataProvider('panelRoutesProvider')]
    public function testLoggedInUsersCanReachEveryPanelRoute(string $name, string $path): void
    {
        $this->assertNull($this->gate($name, $path, users: ['user'], localhost: false, loggedIn: true));
    }

    #[DataProvider('panelRoutesProvider')]
    public function testRoutesOutsideThePanelAreNeverTouched(string $name, string $path): void
    {
        $this->assertNull($this->gate($name, $path, users: [], localhost: false, prefix: '/'));
        $this->assertNull($this->gate($name, $path, users: ['user'], localhost: false, prefix: '/'));
        $this->assertNull($this->gate($name, $path, users: ['user'], localhost: false, prefix: '/panel-extra/'));
    }

    public function testTheCurrentStepOfAPendingLoginIsReachableWithoutLoggingIn(): void
    {
        $this->pendingSteps = ['panel.pages', 'panel.files'];

        $this->assertNull($this->gate('panel.pages', '/pages/', users: ['user'], localhost: false));
    }

    public function testLoginIsStillReachableWhenThePanelRootIsConfiguredWithoutSlashes(): void
    {
        $this->assertNull($this->gate('panel.login', '/login/', users: ['user'], localhost: false, root: 'panel'));
    }

    /**
     * Run the check of the panel on a route
     *
     * @param list<string> $users
     */
    private function gate(string $name, string $path, array $users, bool $localhost, bool $loggedIn = false, string $prefix = self::PANEL_ROOT, string $root = self::PANEL_ROOT): ?RedirectResponse
    {
        $accessGuard = $this->accessGuard($users, $localhost, $loggedIn, $root);

        $route = new Route($name, $path)->prefix($prefix);
        $original = static fn(): string => 'original action';
        $routeActionResolvedEvent = new RouteActionResolvedEvent($route, $original);

        $accessGuard->check($routeActionResolvedEvent);

        $action = $routeActionResolvedEvent->action();
        if ($action === $original) {
            return null;
        }

        $response = $action();
        $this->assertInstanceOf(RedirectResponse::class, $response);

        return $response;
    }

    /**
     * @param list<string> $usernames
     */
    private function accessGuard(array $usernames, bool $localhost, bool $loggedIn, string $root): AccessGuard
    {
        $config = new Config(['system' => ['panel' => ['root' => $root], 'authentication' => ['pendingLogin' => ['duration' => 600]]]], resolved: true);

        $request = new PanelRequestFixture(server: ['REMOTE_ADDR' => $localhost ? '127.0.0.1' : '203.0.113.7', 'REQUEST_METHOD' => 'GET']);

        $users = $this->createStub(Users::class);
        $users->method('isEmpty')->willReturn($usernames === []);
        $users->method('loggedIn')->willReturn($loggedIn ? $this->createStub(User::class) : null);

        if ($this->pendingSteps !== []) {
            $user = $this->user('en');
            $users->method('get')->willReturn($user);
            $request->previousSession = true;
            $request->session()->setPath(TESTS_TMP_PATH);
            $this->pendingRequest = $request;
            $request->session()->set(PendingLogin::SESSION_PENDING_LOGIN_KEY, ['username' => 'user', 'steps' => $this->pendingSteps, 'expires' => time() + 60]);
        }

        return new AccessGuard(App::instance(), $request, $config, $users);
    }

    private function user(string $language): User
    {
        return App::instance()->getService(UserFactory::class)->make([
            'username' => 'user',
            'fullname' => 'Test User',
            'email'    => 'user@example.test',
            'role'     => 'admin',
            'language' => $language,
        ]);
    }

    private function location(RedirectResponse $redirectResponse): ?string
    {
        $location = $redirectResponse->headers()->get('Location');

        return is_string($location) ? $location : null;
    }

    private function path(RedirectResponse $redirectResponse): string
    {
        return (string) parse_url((string) $this->location($redirectResponse), PHP_URL_PATH);
    }
}
