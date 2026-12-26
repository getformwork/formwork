<?php

namespace Formwork\Tests\Unit\Panel;

use Formwork\App;
use Formwork\Assets\Assets;
use Formwork\Config\Config;
use Formwork\Content\ContentServiceProvider;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Files\Exceptions\FileUriGenerationException;
use Formwork\Files\File;
use Formwork\Files\FileUriGenerator;
use Formwork\Http\Request;
use Formwork\Http\Session\Session;
use Formwork\Languages\Languages;
use Formwork\Log\Logger;
use Formwork\Panel\Controllers\ErrorsController;
use Formwork\Panel\Events\PanelLoggedInEvent;
use Formwork\Panel\Panel;
use Formwork\Panel\PanelServiceProvider;
use Formwork\Panel\PendingLogin;
use Formwork\Plugins\Plugins;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Site;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Panel\Fixtures\PanelRequestFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translations;
use Formwork\Users\User;
use Formwork\Users\UserFactory;
use Formwork\Users\Users;
use Formwork\View\ViewFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

/**
 * The route gatekeeper of the panel decides who can reach which panel route, so it is exercised on every route the panel defines
 */
#[CoversClass(PanelServiceProvider::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PanelServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        parent::tearDown();
    }

    public function testPendingLoginsLastTheConfiguredDuration(): void
    {
        $request = new PanelRequestFixture(server: ['REMOTE_ADDR' => '203.0.113.7', 'REQUEST_METHOD' => 'GET']);
        $users = $this->createStub(Users::class);
        $request->session()->setPath(TESTS_TMP_PATH);
        $config = new Config(['system' => array_replace_recursive(App::instance()->config()->getArray('system'), ['authentication' => ['pendingLogin' => ['duration' => 60]]])], resolved: true);
        $container = $this->container($request, $users, [Config::class => $config, Session::class => $request->session()]);

        $before = time();
        $container->get(PendingLogin::class)->start($this->user('en'), ['panel.pages']);

        $expires = $request->session()->get(PendingLogin::SESSION_PENDING_LOGIN_KEY)['expires'];
        $this->assertGreaterThanOrEqual($before + 60, $expires);
        $this->assertLessThanOrEqual(time() + 60, $expires);
    }

    public function testUrisOfTheFilesOfThePanelFollowItsRoot(): void
    {
        $config = App::instance()->config();
        $fileUriGenerator = App::instance()->getService(FileUriGenerator::class);

        $this->assertStringEndsWith('/panel/users/images/avatar.png', $fileUriGenerator->generate(new File($config->getString('system.users.paths.images') . '/avatar.png')));
        $this->assertStringEndsWith('/panel/assets/icons/my%20menu.svg', $fileUriGenerator->generate(new File($config->getString('system.panel.paths.assets') . '/icons/my menu.svg')));

        foreach (['system.users.paths.images', 'system.panel.paths.assets'] as $path) {
            try {
                $fileUriGenerator->generate(new File($config->getString($path) . '-private/file.png'));
                $this->fail('The files of other folders have no URI');
            } catch (FileUriGenerationException) {
            }
        }
    }

    public function testFiltersOfTheSiteAreNotAppliedToThePanel(): void
    {
        $filters = App::instance()->router()->filters();

        foreach (['request.validateSize', 'request.validateCsrf', 'language'] as $name) {
            $this->assertSame(['panel'], $filters->get($name)?->getExceptions());
        }

        $this->assertSame([], $filters->get('cache')?->getExceptions());
    }

    public function testPanelOfLoggedInUsersUsesTheirLanguageAndErrorPages(): void
    {
        $user = $this->user('it');
        $users = $this->createStub(Users::class);
        $users->method('loggedIn')->willReturn($user);

        // Users are logged in only with a previous session
        $request = new PanelRequestFixture(server: ['REMOTE_ADDR' => '203.0.113.7', 'REQUEST_METHOD' => 'GET']);
        $request->previousSession = true;
        $container = $this->container($request, $users);
        $translations = App::instance()->translations();
        $current = $translations->getCurrent()->code();

        try {
            $container->get(Panel::class);

            $this->assertSame('it', $translations->getCurrent()->code());
            // The errors of the panel are shown by its own controller
            $this->assertSame(ErrorsController::class, new ReflectionMethod($container, 'resolveAlias')->invoke($container, ErrorsControllerInterface::class));
        } finally {
            $translations->setCurrent($current);
        }
    }

    public function testPanelLanguageIsKeptWhenTheLanguagesOfTheSiteAreLoadedLater(): void
    {
        $user = $this->user('it');
        $users = $this->createStub(Users::class);
        $users->method('loggedIn')->willReturn($user);

        $request = new PanelRequestFixture(server: ['REMOTE_ADDR' => '203.0.113.7', 'REQUEST_METHOD' => 'GET']);
        $request->previousSession = true;
        // The languages of the site would make their default language the current translation
        $config = new Config(['system' => App::instance()->config()->getArray('system'), 'site' => ['languages' => ['available' => ['en'], 'httpPreferred' => false]]], resolved: true);
        $container = $this->container($request, $users, [Config::class => $config]);
        $translations = App::instance()->translations();
        $current = $translations->getCurrent()->code();

        try {
            $container->get(Panel::class);

            $container->get(Languages::class);

            $this->assertSame('it', $translations->getCurrent()->code());
        } finally {
            $translations->setCurrent($current);
        }
    }

    public function testLoginsAreLogged(): void
    {
        $user = $this->user('en');
        $request = new Request(server: ['REMOTE_ADDR' => '203.0.113.7', 'REQUEST_METHOD' => 'GET']);

        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('info')->with('Panel user {username} logged in', ['username' => 'user']);

        $container = $this->container($request, $this->createStub(Users::class), ['logger.panel' => $logger]);
        $container->get(Panel::class);

        $container->get(EventDispatcher::class)->dispatch(new PanelLoggedInEvent($user, $request));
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

    /**
     * Create a container with the services needed by the panel
     *
     * @param array<string, object> $services Services to use in place of the default ones
     */
    private function container(Request $request, Users $users, array $services = []): Container
    {
        $app = App::instance();
        $container = new Container();
        new ContentServiceProvider()->register($container);
        new PanelServiceProvider()->register($container);

        foreach ([
            Container::class       => $container,
            App::class             => $app,
            Config::class          => $app->config(),
            Request::class         => $request,
            Users::class           => $users,
            Translations::class    => $app->translations(),
            Assets::class          => $app->assets(),
            EventDispatcher::class => new EventDispatcher(),
            Site::class            => $app->site(),
            Schemes::class         => $app->schemes(),
            ViewFactory::class     => $app->getService(ViewFactory::class),
            Plugins::class         => $app->plugins(),
            'logger.panel'         => $this->createStub(Logger::class),
            ...$services,
        ] as $name => $service) {
            $container->define($name, $service);
        }

        return $container;
    }
}
