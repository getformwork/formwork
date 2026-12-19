<?php

namespace Formwork\Tests\Unit\Panel;

use Formwork\Assets\Assets;
use Formwork\Authentication\Exceptions\UserNotLoggedException;
use Formwork\Cms\App;
use Formwork\Cms\Site;
use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Request;
use Formwork\Http\Session\MessageType;
use Formwork\Panel\Events\PanelActionsLoadedEvent;
use Formwork\Panel\Events\PanelNavigationLoadedEvent;
use Formwork\Panel\Events\PanelSectionsLoadedEvent;
use Formwork\Panel\Modals\Modals;
use Formwork\Panel\Navigation\NavigationItem;
use Formwork\Panel\Notifications\Notification;
use Formwork\Panel\Notifications\NotificationCollection;
use Formwork\Panel\Panel;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Tests\Unit\Panel\Fixtures\PanelRequestFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translations;
use Formwork\Users\ColorScheme;
use Formwork\Users\Permissions;
use Formwork\Users\User;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;
use ValueError;

#[CoversClass(Panel::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PanelTest extends TestCase
{
    private ?Request $request = null;

    protected function tearDown(): void
    {
        if ($this->request?->session()->isStarted()) {
            $this->request->session()->save();
        }

        parent::tearDown();
    }

    public function testCsrfTokenNameIsStable(): void
    {
        $this->assertSame('panel', $this->panel()->csrfTokenName());
    }

    public function testPathIsTheConfiguredOne(): void
    {
        $this->assertSame('/custom/panel', $this->panel(system: ['panel' => ['path' => '/custom/panel']])->path());
    }

    #[DataProvider('rootProvider')]
    public function testRootIsNormalizedWithSlashes(string $root, string $expected): void
    {
        $this->assertSame($expected, $this->panel(root: $root)->root());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rootProvider(): iterable
    {
        yield 'with surrounding slashes' => ['/panel/', '/panel/'];
        yield 'without trailing slash' => ['/panel', '/panel/'];
        yield 'nested' => ['/admin/panel', '/admin/panel/'];
        yield 'with duplicated slashes' => ['/panel//', '/panel/'];
    }

    public function testUriIsRelativeToTheRequestRoot(): void
    {
        $panel = $this->panel(server: ['SCRIPT_NAME' => '/sub/index.php']);

        $this->assertSame('/sub/panel/', $panel->uri());
    }

    public function testUrisAreBuiltFromRoutes(): void
    {
        $panel = $this->panel();

        $this->assertSame('/panel/', $panel->uri());
        $this->assertSame('/panel/pages/', $panel->uri('/pages/'));
        $this->assertSame('/panel/pages/', $panel->uri('pages/'));
    }

    public function testRouteIsRelativeToThePanelRoot(): void
    {
        $this->assertSame('/pages/new/', $this->panel(server: ['REQUEST_URI' => '/panel/pages/new/'])->route());
    }

    public function testRouteOfThePanelIndexIsTheRoot(): void
    {
        $this->assertSame('/', $this->panel(server: ['REQUEST_URI' => '/panel/'])->route());
    }

    public function testRouteOutsideThePanelRootIsRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('The request URI is outside the panel root');

        $this->panel(server: ['REQUEST_URI' => '/other/pages/'])->route();
    }

    public function testRouteOfASiblingPathWithTheSamePrefixIsRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('The request URI is outside the panel root');

        $this->panel(server: ['REQUEST_URI' => '/panelist/pages/'])->route();
    }

    public function testNobodyIsLoggedInWithoutAPreviousSession(): void
    {
        $this->assertFalse($this->panel(user: $this->createStub(User::class))->isLoggedIn());
    }

    public function testUserIsLoggedInWithAPreviousSessionAndAnAuthenticatedUser(): void
    {
        $this->assertTrue($this->panel(user: $this->createStub(User::class), previousSession: true)->isLoggedIn());
    }

    public function testUserIsNotLoggedInWithAPreviousSessionButNoAuthenticatedUser(): void
    {
        $this->assertFalse($this->panel(previousSession: true)->isLoggedIn());
    }

    public function testLoggedInUserIsReturned(): void
    {
        $user = $this->createStub(User::class);

        $this->assertSame($user, $this->panel(user: $user)->user());
    }

    public function testUserIsRequired(): void
    {
        $this->expectException(UserNotLoggedException::class);
        $this->expectExceptionMessage('No user is logged in');

        $this->panel()->user();
    }

    public function testNotificationsAreEmptyByDefault(): void
    {
        $this->assertTrue($this->panel()->notifications()->isEmpty());
    }

    public function testNotificationsAreReturnedWithTheirTypeAndRemoved(): void
    {
        $panel = $this->panel();

        $panel->notify('Saved', 'success');
        $panel->notify('Careful', 'warning');
        $panel->notify('Failed', 'error');

        $notifications = $panel->notifications();

        $this->assertCount(3, $notifications);
        $this->assertSame([
            ['text' => 'Saved', 'type' => 'success', 'interval' => 5000],
            ['text' => 'Careful', 'type' => 'warning', 'interval' => 5000],
            ['text' => 'Failed', 'type' => 'error', 'interval' => 5000],
        ], $notifications->toArray());
        $this->assertTrue($panel->notifications()->isEmpty());
    }

    public function testNotificationsOfTheSameTypeArePreserved(): void
    {
        $panel = $this->panel();

        $panel->notify('Image uploaded', 'success');
        $panel->notify('Profile saved', 'success');

        $this->assertSame(['Image uploaded', 'Profile saved'], array_column($panel->notifications()->toArray(), 'text'));
    }

    public function testNotificationsDefaultToTheInfoType(): void
    {
        $panel = $this->panel();

        $panel->notify('Hello');

        $this->assertEquals(new NotificationCollection([new Notification('Hello', MessageType::Info, 5000)]), $panel->notifications());
    }

    public function testInvalidNotificationTypesAreRejected(): void
    {
        $this->expectException(ValueError::class);
        $this->expectExceptionMessage('"bogus" is not a valid backing value for enum Formwork\Http\Session\MessageType');

        $this->panel()->notify('Hello', 'bogus');
    }

    public function testModalsAreProvided(): void
    {
        $modals = $this->createStub(Modals::class);

        $this->assertSame($modals, $this->panel(modals: $modals)->modals());
    }

    public function testAssetsAccessIsDeprecated(): void
    {
        $assets = $this->createStub(Assets::class);
        $panel = $this->panel(assets: $assets);

        $result = null;
        $messages = $this->captureDeprecations(function () use ($panel, &$result): void {
            $result = $panel->assets();
        });

        $this->assertSame($assets, $result);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('deprecated', $messages[0]);
    }

    #[DataProvider('deprecatedMethodsProvider')]
    public function testDeprecatedMethodsReturnWhatTheirReplacementsDo(string $method, string $replacement): void
    {
        $panel = $this->panel();

        $result = null;
        $messages = $this->captureDeprecations(function () use ($panel, $method, &$result): void {
            $result = $panel->{$method}();
        });

        $this->assertSame($panel->{$replacement}(), $result);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString("{$replacement}()", $messages[0]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function deprecatedMethodsProvider(): iterable
    {
        yield 'CSRF token name' => ['getCsrfTokenName', 'csrfTokenName'];
        yield 'root' => ['panelRoot', 'root'];
        yield 'URI' => ['panelUri', 'uri'];
    }

    #[DataProvider('colorSchemeProvider')]
    public function testColorSchemeFollowsTheConfig(string $configured, ColorScheme $expected, string $compatible): void
    {
        $panel = $this->panel(system: ['panel' => ['colorScheme' => $configured]]);

        $this->assertSame($expected, $panel->colorScheme());
        $this->assertSame($compatible, $panel->compatibleColorSchemes());
    }

    /**
     * @return iterable<string, array{string, ColorScheme, string}>
     */
    public static function colorSchemeProvider(): iterable
    {
        yield 'light' => ['light', ColorScheme::Light, 'light'];
        yield 'dark' => ['dark', ColorScheme::Dark, 'dark'];
    }

    public function testAutomaticColorSchemeUsesThePreferenceCookie(): void
    {
        $panel = $this->panel(system: ['panel' => ['colorScheme' => 'auto']], cookies: ['formwork_preferred_color_scheme' => 'dark']);

        $this->assertSame(ColorScheme::Dark, $panel->colorScheme());
        $this->assertSame('light dark', $panel->compatibleColorSchemes());
    }

    public function testAutomaticColorSchemeWithoutACookieStaysAutomatic(): void
    {
        $panel = $this->panel(system: ['panel' => ['colorScheme' => 'auto']]);

        $this->assertSame(ColorScheme::Auto, $panel->colorScheme());
    }

    #[DataProvider('invalidCookieProvider')]
    public function testInvalidColorSchemeCookiesAreIgnored(string $value): void
    {
        $panel = $this->panel(system: ['panel' => ['colorScheme' => 'auto']], cookies: ['formwork_preferred_color_scheme' => $value]);

        $this->assertSame(ColorScheme::Auto, $panel->colorScheme());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCookieProvider(): iterable
    {
        yield 'unknown scheme' => ['sepia'];
        yield 'empty' => [''];
        yield 'different case' => ['DARK'];
    }

    public function testUserColorSchemeTakesPrecedenceWhenLoggedIn(): void
    {
        $user = $this->createStub(User::class);
        $user->method('colorScheme')->willReturn(ColorScheme::Dark);

        $panel = $this->panel(system: ['panel' => ['colorScheme' => 'light']], user: $user, previousSession: true);

        $this->assertSame(ColorScheme::Dark, $panel->colorScheme());
        $this->assertSame('dark', $panel->compatibleColorSchemes());
    }

    public function testAvailableTranslationsAreListedFromThePanelTranslations(): void
    {
        $translations = $this->panel()->availableTranslations();

        $this->assertArrayHasKey('en', $translations);
        $this->assertSame('English (en)', $translations['en']);
        $this->assertSame(array_keys($translations), array_values(array_unique(array_keys($translations))));

        $sorted = $translations;
        ksort($sorted);

        $this->assertSame($sorted, $translations);
    }

    public function testAvailableTranslationsAreReadFromThePathOfEachPanel(): void
    {
        foreach (['first' => ['it.yaml', 'readme.txt'], 'second' => ['de.yaml']] as $directory => $files) {
            FileSystem::createDirectory(TESTS_TMP_PATH . "/{$directory}", recursive: true);
            foreach ($files as $file) {
                FileSystem::write(TESTS_TMP_PATH . "/{$directory}/{$file}", '');
            }
        }

        $first = $this->panel(system: ['translations' => ['paths' => ['panel' => TESTS_TMP_PATH . '/first']]]);
        $second = $this->panel(system: ['translations' => ['paths' => ['panel' => TESTS_TMP_PATH . '/second']]]);

        $this->assertSame(['it'], array_keys($first->availableTranslations()));
        $this->assertSame(['de'], array_keys($second->availableTranslations()));
    }

    public function testNavigationIsBuiltFromTheConfigAndDispatchedToListeners(): void
    {
        $events = new EventDispatcher();
        $events->on('panelNavigationLoaded', function (PanelNavigationLoadedEvent $event): void {
            $event->navigation()->set('second', new NavigationItem('second', ['label' => fn() => 'Second', 'uri' => '/second/']));
        });

        $navigationFile = TESTS_TMP_PATH . '/navigation.php';
        FileSystem::write($navigationFile, "<?php\nreturn fn(\\Formwork\\Translations\\Translation \$translation) => ['first' => ['label' => 'First', 'uri' => '/first/', 'badge' => fn() => '3']];\n");

        $panel = $this->panel(system: ['panel' => ['config' => ['navigation' => $navigationFile]]], events: $events);

        $navigation = $panel->navigation();

        $this->assertSame(['first', 'second'], $navigation->keys());
        $this->assertSame('3', $navigation->get('first')?->badge());
        $this->assertSame('Second', $navigation->get('second')?->label());
        $this->assertSame($navigation, $panel->navigation());
    }

    public function testActionsAreBuiltFromTheConfigAndDispatchedOncePerGroup(): void
    {
        $events = new EventDispatcher();
        $groups = [];
        $events->on('panelActionsLoaded', function (PanelActionsLoadedEvent $event) use (&$groups): void {
            $groups[] = $event->group();
            $event->actions()->remove('second');
        });

        $panel = $this->panelWithActions($events);

        $this->assertSame(['first'], $panel->actions('foo.header', ['value' => 'foo'])->keys());
        $this->assertSame(['first'], $panel->actions('foo.header', ['value' => 'bar'])->keys());
        $this->assertSame([], $panel->actions('bar.header')->keys());
        $this->assertSame(['foo.header', 'bar.header'], $groups);
    }

    public function testOnlyTheActionsOfTheSectionOfTheGroupAreLoaded(): void
    {
        $this->assertSame(['first'], $this->panelWithActions()->actions('foo.header', ['value' => 'foo'])->keys());
    }

    public function testActionsAreResolvedWithTheContext(): void
    {
        $panel = $this->panelWithActions();

        $this->assertSame('foo', $panel->actions('foo.header', ['value' => 'foo'])->get('first')?->label());
        $this->assertSame('bar', $panel->actions('foo.header', ['value' => 'bar'])->get('first')?->label());
    }

    public function testActionsWithoutTheNeededPermissionsAreRemoved(): void
    {
        $this->assertSame(['first'], $this->panelWithActions(permissions: [])->actions('foo.header', ['value' => 'foo'])->keys());
        $this->assertSame(['first', 'second'], $this->panelWithActions(permissions: ['panel.foo' => true])->actions('foo.header', ['value' => 'foo'])->keys());
    }

    public function testDashboardLinksToToolsNeedTheirPermissionsOnly(): void
    {
        $user = $this->createStub(User::class);
        $user->method('permissions')->willReturn(new Permissions(['panel.tools' => true, 'panel.options' => false]));

        $actions = $this->panel(user: $user)->actions('dashboard.welcome.toolbar');

        $this->assertSame(['backups', 'updates'], $actions->keys());
    }

    public function testSectionsAreBuiltFromTheConfigAndDispatchedOncePerGroup(): void
    {
        $events = new EventDispatcher();
        $groups = [];
        $events->on('panelSectionsLoaded', function (PanelSectionsLoadedEvent $event) use (&$groups): void {
            $groups[] = $event->group();
            $event->sections()->remove('second');
        });

        $panel = $this->panelWithSections($events, ['panel.foo' => true]);

        $this->assertSame(['first'], $panel->sections('foo.index', ['value' => 'foo'])->keys());
        $this->assertSame(['first'], $panel->sections('foo.index', ['value' => 'bar'])->keys());
        $this->assertSame([], $panel->sections('bar.index')->keys());
        $this->assertSame(['foo.index', 'bar.index'], $groups);
    }

    public function testOnlyTheSectionsOfTheAreaOfTheGroupAreLoaded(): void
    {
        $this->assertSame(['first'], $this->panelWithSections()->sections('foo.index', ['value' => 'foo'])->keys());
    }

    public function testSectionsAreResolvedWithTheContext(): void
    {
        $panel = $this->panelWithSections();

        $this->assertSame('foo', $panel->sections('foo.index', ['value' => 'foo'])->get('first')?->title());
        $this->assertSame(['value' => 'bar'], $panel->sections('foo.index', ['value' => 'bar'])->get('first')?->vars());
    }

    public function testSectionsWithoutTheNeededPermissionsAreRemoved(): void
    {
        $this->assertSame(['first'], $this->panelWithSections()->sections('foo.index', ['value' => 'foo'])->keys());
        $this->assertSame(['first', 'second'], $this->panelWithSections(permissions: ['panel.foo' => true])->sections('foo.index', ['value' => 'foo'])->keys());
    }

    /**
     * @param array<string, bool> $permissions
     */
    private function panelWithSections(?EventDispatcher $events = null, array $permissions = []): Panel
    {
        $sectionsPath = FileSystem::joinPaths(TESTS_TMP_PATH, 'sections');
        if (!FileSystem::isDirectory($sectionsPath, assertExists: false)) {
            FileSystem::createDirectory($sectionsPath);
        }
        FileSystem::write(FileSystem::joinPaths($sectionsPath, 'foo.php'), <<<'PHP'
            <?php
            return fn() => ['foo.index' => [
                'first'  => ['view' => '@panel.first', 'title' => fn(string $value) => $value, 'vars' => fn(string $value) => ['value' => $value]],
                'second' => ['view' => '@panel.second', 'permissions' => 'panel.foo', 'vars' => fn(string $value) => ['value' => $value]],
                'third'  => ['view' => '@panel.third', 'visible' => false, 'vars' => fn() => throw new \RuntimeException('The variables of hidden sections are prepared')],
            ]];
            PHP);
        FileSystem::write(FileSystem::joinPaths($sectionsPath, 'baz.php'), "<?php\nthrow new \\RuntimeException('The sections of other areas are loaded');\n");

        $user = $this->createStub(User::class);
        $user->method('permissions')->willReturn(new Permissions($permissions));

        return $this->panel(system: ['panel' => ['config' => ['sections' => $sectionsPath]]], user: $user, events: $events);
    }

    /**
     * @param array<string, bool> $permissions
     */
    private function panelWithActions(?EventDispatcher $events = null, array $permissions = []): Panel
    {
        $actionsPath = FileSystem::joinPaths(TESTS_TMP_PATH, 'actions');
        if (!FileSystem::isDirectory($actionsPath, assertExists: false)) {
            FileSystem::createDirectory($actionsPath);
        }
        FileSystem::write(FileSystem::joinPaths($actionsPath, 'foo.php'), "<?php\nreturn fn() => ['foo.header' => ['first' => ['label' => fn(string \$value) => \$value], 'second' => ['permissions' => 'panel.foo']]];\n");
        FileSystem::write(FileSystem::joinPaths($actionsPath, 'baz.php'), "<?php\nthrow new \\RuntimeException('The actions of other sections are loaded');\n");

        $user = $this->createStub(User::class);
        $user->method('permissions')->willReturn(new Permissions($permissions));

        return $this->panel(system: ['panel' => ['config' => ['actions' => $actionsPath]]], user: $user, events: $events);
    }

    /**
     * @param array<string, mixed>  $system
     * @param array<string, string> $server
     * @param array<string, string> $cookies
     */
    private function panel(
        string $root = '/panel/',
        array $system = [],
        array $server = [],
        array $cookies = [],
        ?User $user = null,
        ?Modals $modals = null,
        ?Assets $assets = null,
        ?EventDispatcher $events = null,
        bool $previousSession = false,
    ): Panel {
        $app = App::instance();

        $config = new Config(['system' => array_replace_recursive($app->config()->get('system'), ['panel' => ['root' => $root]], $system)], resolved: true);

        $sessionPath = TESTS_TMP_PATH . '/sessions';
        if (!FileSystem::isDirectory($sessionPath, assertExists: false)) {
            FileSystem::createDirectory($sessionPath, recursive: true);
        }

        $request = new PanelRequestFixture([], [], $cookies, [], [
            'REQUEST_METHOD' => 'GET',
            'SERVER_NAME'    => 'localhost',
            'SERVER_PORT'    => '80',
            'SCRIPT_NAME'    => '/index.php',
            ...$server,
        ]);
        $request->session()->setPath($sessionPath);
        $request->previousSession = $previousSession;

        $this->request = $request;

        $translations = new Translations($config);
        $translations->loadFromPath(TestInstallation::systemPath() . '/translations');
        $translations->loadFromPath(TestInstallation::rootPath() . '/panel/translations');
        $translations->setCurrent('en');

        $users = $this->createStub(Users::class);
        $users->method('loggedIn')->willReturn($user);

        $container = new Container();
        $container->define(App::class, $app);
        $container->define(Site::class, $this->createStub(Site::class));

        $panel = new Panel(
            $container,
            $config,
            $request,
            $users,
            $modals ?? $this->createStub(Modals::class),
            $translations,
            $assets ?? $this->createStub(Assets::class),
            $events ?? new EventDispatcher(),
        );

        // The config files of the panel ask for the panel, like in the application
        $container->define(Panel::class, $panel);

        return $panel;
    }
}
