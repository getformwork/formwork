<?php

namespace Formwork\Tests\Unit;

use ErrorException;
use Formwork\App;
use Formwork\Assets\Assets;
use Formwork\Cache\CacheServiceProvider;
use Formwork\Config\Config;
use Formwork\CoreServiceProvider;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\Dynamic\DynamicFieldVars;
use Formwork\Files\FilesServiceProvider;
use Formwork\Http\FileResponse;
use Formwork\Http\Request;
use Formwork\Http\ResponseStatus;
use Formwork\Interpolator\Interpolator;
use Formwork\Log\Handler\HandlerInterface;
use Formwork\Log\LoggerManager;
use Formwork\Pages\Page;
use Formwork\Pages\PagesServiceProvider;
use Formwork\Plugins\Plugins;
use Formwork\Router\Router;
use Formwork\Router\UriGenerator;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Services\Exceptions\ServiceNotFoundException;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Site;
use Formwork\Templates\Templates;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Log\Fixtures\RecordingHandlerFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Translations\Translations;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use LogicException;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(App::class)]
#[CoversClass(CacheServiceProvider::class)]
#[CoversClass(CoreServiceProvider::class)]
#[CoversClass(PagesServiceProvider::class)]
#[CoversClass(FilesServiceProvider::class)]
#[UsesApplication]
final class AppTest extends TestCase
{
    /**
     * @var (callable(int, string, string, int): bool)|null
     */
    private static $errorHandler;

    private int $errorReporting;

    protected function setUp(): void
    {
        parent::setUp();
        // PHPUnit narrows the error reporting level while its own handler is active
        $this->errorReporting = error_reporting(E_ALL);
    }

    protected function tearDown(): void
    {
        error_reporting($this->errorReporting);
        parent::tearDown();
    }

    public function testVersionIsAValidSemanticVersion(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', App::VERSION);
    }

    public function testInstanceIsShared(): void
    {
        $this->assertSame(App::instance(), App::instance());
    }

    public function testOnlyOneApplicationCanBeCreated(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The application has already been created');

        new App('/another/installation');
    }

    public function testInstanceIsNotAvailableBeforeTheApplicationIsCreated(): void
    {
        $app = App::instance();
        $reflectionProperty = new ReflectionProperty(App::class, 'instance');
        $reflectionProperty->setValue(null, null);

        try {
            $this->expectException(LogicException::class);
            $this->expectExceptionMessageIsOrContains('The application has not been created yet');

            App::instance();
        } finally {
            $reflectionProperty->setValue(null, $app);
        }
    }

    public function testRootPathIsTheOneOfTheTestInstallation(): void
    {
        $rootPath = App::instance()->rootPath();

        $this->assertStringStartsWith(sys_get_temp_dir() . '/formwork-tests-', $rootPath);
        $this->assertDirectoryExists($rootPath . '/site');
        $this->assertSame($rootPath . '/site/content/pages', App::instance()->config()->getString('system.pages.path'));
    }

    public function testSystemPathIsTheDirectoryOfFormwork(): void
    {
        $this->assertSame(dirname(__DIR__, 2), App::instance()->systemPath());
        $this->assertDirectoryExists(App::instance()->systemPath() . '/config');
    }

    public function testLoadingTwiceDoesNothing(): void
    {
        $app = App::instance();
        $container = new ReflectionProperty($app, 'container')->getValue($app);
        $resolved = new ReflectionProperty($container, 'resolved')->getValue($container);

        $app->load();

        $this->assertSame(array_keys($resolved), array_keys(new ReflectionProperty($container, 'resolved')->getValue($container)));
    }

    public function testUnloadingStartsTheNextLoadFromScratch(): void
    {
        $app = App::instance();
        $site = $app->site();

        try {
            $app->unload();
            $app->load();

            $this->assertNotSame($site, $app->site());
            $this->assertSame($app, $app->site()->get('app'));
        } finally {
            $this->reload();
        }
    }

    public function testDynamicFieldVariablesBelongToTheLastLoad(): void
    {
        $app = App::instance();

        try {
            $app->unload();
            $app->load();
            $app->schemes();

            $this->assertSame($app->site(), App::instance()->getService(DynamicFieldVars::class)->all()['site']);
        } finally {
            $this->reload();
        }
    }

    public function testDynamicFieldVariablesAreExplicit(): void
    {
        $app = App::instance();

        try {
            $app->unload();
            $app->load();
            $app->schemes();

            $vars = App::instance()->getService(DynamicFieldVars::class)->all();

            $this->assertSame(['site', 'user', 'languages', 'mimeTypes', 'translations'], array_keys($vars));
            $this->assertSame($app->site()->content('users')->current(), $vars['user']);

            $translations = Interpolator::interpolate('translations.available()', $vars);
            $this->assertIsArray($translations);
            $this->assertCount(15, $translations);
            $this->assertSame('de', array_key_first($translations));
            $this->assertSame('English (en)', $translations['en']);
        } finally {
            $this->reload();
        }
    }

    public function testCurrentPageIsForgottenAfterUnloading(): void
    {
        $app = App::instance();
        $this->assertNull($app->site()->currentPage());

        try {
            $page = $app->site()->content('pages')->index();
            $this->assertFalse($page->isCurrent());
            $this->assertSame($page, $app->site()->setCurrentPage($page));
            $this->assertSame($page, $app->site()->currentPage());
            $this->assertTrue($page->isCurrent());

            $app->unload();
            $app->load();
            $this->assertNull($app->site()->currentPage());
        } finally {
            $this->reload();
        }
    }

    public function testExceptionsWhileHandlingOtherExceptionsDoNotHideTheOriginalOne(): void
    {
        $app = App::instance();
        $pluginPath = $app->rootPath() . '/site/plugins/app-broken-demo';
        $configFile = $app->rootPath() . '/site/config/plugins/app-broken-demo.yaml';

        FileSystem::createDirectory($pluginPath . '/routes', recursive: true);
        FileSystem::write($pluginPath . '/app-broken-demo.php', "<?php\n\nnamespace Formwork\\Plugins;\n\nclass AppBrokenDemoPlugin extends Plugin\n{\n    public function boot(\\Formwork\\App \$app): void\n    {\n        \$app->events()->on('exceptionThrown', fn() => throw new \\LogicException('Broken listener'));\n    }\n}\n");
        FileSystem::write($pluginPath . '/routes/site.php', "<?php\n\nreturn ['routes' => ['broken' => ['path' => '/about/', 'action' => fn() => throw new RuntimeException('Broken page')]]];\n");
        FileSystem::write($configFile, "enabled: true\n");

        try {
            $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/about/', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80']);

            $this->assertSame('Broken page', $this->captureException(RuntimeException::class, static fn() => $app->handle($request))->getMessage());
        } finally {
            FileSystem::deleteDirectory($pluginPath, recursive: true);
            FileSystem::delete($configFile);
            $this->reload();
        }
    }

    #[BackupGlobals(true)]
    public function testRequestsAreBuiltFromTheGlobalsOfEachLoad(): void
    {
        $app = App::instance();

        try {
            $this->setRequestGlobals('/about/');
            $app->unload();
            $app->load();

            $response = $app->router()->dispatch();

            $this->assertSame(ResponseStatus::OK, $response->status());
            $this->assertStringContainsString('About content', $response->content());
        } finally {
            $this->reload();
        }
    }

    #[DataProvider('handledRequestProvider')]
    public function testHandledRequestsAreTheGivenOnesNotTheGlobalOnes(string $uri, ResponseStatus $status, string $content): void
    {
        $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80']);

        try {
            $response = App::instance()->handle($request);

            $this->assertSame($request, App::instance()->request());
            $this->assertSame($status, $response->status());
            $this->assertStringContainsString($content, $response->content());
        } finally {
            $this->reload();
        }
    }

    /**
     * @return iterable<string, array{string, ResponseStatus, string}>
     */
    public static function handledRequestProvider(): iterable
    {
        yield 'a page' => ['/about/', ResponseStatus::OK, 'About content'];
        yield 'a missing page' => ['/missing/', ResponseStatus::NotFound, 'Page Not Found content'];
    }

    public function testResponsesOfHeadRequestsHaveNoBody(): void
    {
        $request = new Request(server: ['REQUEST_METHOD' => 'HEAD', 'REQUEST_URI' => '/about/', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80']);

        try {
            $response = App::instance()->handle($request);

            $this->assertSame(ResponseStatus::OK, $response->status());
            $this->assertSame('', $response->content());
        } finally {
            $this->reload();
        }
    }

    public function testEnabledPluginsAddPublicRoutesAndCommands(): void
    {
        $app = App::instance();
        $pluginPath = $app->rootPath() . '/site/plugins/app-site-demo';
        $configFile = $app->rootPath() . '/site/config/plugins/app-site-demo.yaml';

        FileSystem::createDirectory($pluginPath . '/routes', recursive: true);
        FileSystem::write($pluginPath . '/app-site-demo.php', "<?php\n\nnamespace Formwork\\Plugins;\n\nclass AppSiteDemoPlugin extends Plugin\n{\n    public function boot(\\Formwork\\App \$app): void\n    {\n        \$app->commands()->add('demo', \\Formwork\\Commands\\CacheCommand::class);\n    }\n}\n");
        FileSystem::write($pluginPath . '/routes/site.php', "<?php\n\nreturn ['routes' => ['demo' => ['path' => '/about/', 'action' => fn() => new Formwork\\Http\\Response('from the plugin')]]];\n");
        FileSystem::write($configFile, "enabled: true\n");

        try {
            // The routes of the plugins go before the ones of the pages
            $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/about/', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80']);

            $this->assertSame('from the plugin', $app->handle($request)->content());
            $this->assertTrue($app->commands()->has('demo'));
        } finally {
            FileSystem::deleteDirectory($pluginPath, recursive: true);
            FileSystem::delete($configFile);
            $this->reload();
        }

        $this->assertFalse($app->commands()->has('demo'));
    }

    public function testFilesWithCharactersNotAllowedInUrisAreServedFromTheirUri(): void
    {
        $app = App::instance();
        $path = $app->site()->content('pages')->find('/about/')?->path() . 'My photo #1.png';
        imagepng(imagecreatetruecolor(2, 2), $path);

        try {
            $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/about/My%20photo%20%231.png', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80']);

            $response = $app->handle($request);

            $this->assertInstanceOf(FileResponse::class, $response);
            $this->assertSame(ResponseStatus::OK, $response->status());
        } finally {
            FileSystem::delete($path);
            $this->reload();
        }
    }

    public function testPagesStillInTheOldDirectoryAreReportedInsteadOfDisplayingAnEmptySite(): void
    {
        $app = App::instance();
        $path = $app->config()->getString('system.pages.path');
        $oldPath = $app->rootPath() . '/site/pages';
        FileSystem::moveDirectory($path, $oldPath);

        try {
            $this->reload();

            try {
                $app->site()->pages();
                $this->fail('The old directory has not been detected');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString("must be moved from \"{$oldPath}\" to \"{$path}\"", $e->getMessage());
            }

            // The old directory can still be used if it is the one written in the configuration
            $app->config()->set('system.pages.path', $oldPath);
            $this->assertInstanceOf(Page::class, $app->site()->content('pages')->find('/about/'));
        } finally {
            FileSystem::moveDirectory($oldPath, $path);
            $this->reload();
        }
    }

    public function testExceptionsWhileHandlingRequestsGetAnErrorResponse(): void
    {
        $app = App::instance();
        $template = $app->config()->getString('system.templates.path') . '/broken.php';
        $page = $app->config()->getString('system.pages.path') . '/broken';
        FileSystem::write($template, '<?php throw new RuntimeException("Broken template");');
        FileSystem::createDirectory($page);
        FileSystem::write($page . '/broken.md', "---\ntitle: Broken\n---\n");

        try {
            $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/broken/', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80']);

            $this->expectErrorLog();

            // Error responses clean all the output buffers, including the one of PHPUnit
            $this->suspendOutputBuffering();

            try {
                $response = $app->handle($request);
            } finally {
                $this->resumeOutputBuffering();
            }

            $this->assertSame(ResponseStatus::InternalServerError, $response->status());
        } finally {
            FileSystem::delete($template);
            FileSystem::delete($page, recursive: true);
            $this->reload();
        }
    }

    #[BackupGlobals(true)]
    public function testRunningSendsTheResponseToTheRequestOfTheGlobals(): void
    {
        $this->setRequestGlobals('/about/');

        ob_start();

        try {
            $response = App::instance()->run();
        } finally {
            $output = (string) ob_get_clean();
            // The error handler is installed when the application runs
            restore_error_handler();
            $this->reload();
        }

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertStringContainsString('About content', $output);
    }

    #[DataProvider('provideRequestsWithoutRoutes')]
    public function testRequestsWithoutARouteAreNotServerErrors(string $method, ?string $requestedWith, ResponseStatus $status, ?string $allow): void
    {
        $request = new Request(server: [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI'    => '/about/',
            'SCRIPT_NAME'    => '/index.php',
            'SERVER_NAME'    => 'localhost',
            'SERVER_PORT'    => '80',
            ...($requestedWith !== null ? ['HTTP_X_REQUESTED_WITH' => $requestedWith] : []),
        ]);

        // Error responses clean all the output buffers, including the one of PHPUnit
        $this->suspendOutputBuffering();

        try {
            $response = App::instance()->handle($request);
        } finally {
            $this->resumeOutputBuffering();
            $this->reload();
        }

        $this->assertSame($status, $response->status());
        $this->assertSame($allow, $response->headers()->get('Allow'));
    }

    /**
     * @return iterable<string, array{string, string|null, ResponseStatus, string|null}>
     */
    public static function provideRequestsWithoutRoutes(): iterable
    {
        yield 'a method the pages do not accept' => ['PUT', null, ResponseStatus::MethodNotAllowed, 'GET, POST, HEAD'];
        yield 'a page requested by a script' => ['GET', 'XMLHttpRequest', ResponseStatus::NotFound, null];
        yield 'a method which is not supported' => ['PROPFIND', null, ResponseStatus::NotImplemented, null];
    }

    #[BackupGlobals(true)]
    #[DataProvider('provideFatalErrorAddresses')]
    public function testErrorsInTheConfigurationAreReported(string $address, bool $hasDetails): void
    {
        $configFile = App::instance()->rootPath() . '/site/config/site.yaml';
        $config = FileSystem::exists($configFile) ? FileSystem::read($configFile) : null;

        FileSystem::write($configFile, "title: [<b>\n");
        $this->setRequestGlobals('/about/');
        $_SERVER['REMOTE_ADDR'] = $address;

        $this->expectErrorLog();
        ob_start();

        try {
            $response = App::instance()->run();
        } finally {
            $output = (string) ob_get_clean();
            restore_error_handler();

            if ($config !== null) {
                FileSystem::write($configFile, $config);
            } else {
                FileSystem::delete($configFile);
            }

            $this->reload();
        }

        $this->assertSame(ResponseStatus::InternalServerError, $response->status());
        $this->assertStringContainsString('Oops, something went wrong!', $output);
        $this->assertSame($hasDetails, str_contains($output, 'site.yaml'));
        $this->assertStringNotContainsString('<b>', $output);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideFatalErrorAddresses(): iterable
    {
        yield 'with the details on the local computer' => ['127.0.0.1', true];
        yield 'without the details for visitors' => ['203.0.113.7', false];
    }

    public function testLoadingDoesNotInstallTheErrorHandler(): void
    {
        $before = set_error_handler(static fn(): bool => false);
        restore_error_handler();

        try {
            App::instance()->unload();
            App::instance()->load();
        } finally {
            $this->reload();
        }

        $after = set_error_handler(static fn(): bool => false);
        restore_error_handler();

        $this->assertSame($before, $after);
    }

    // Service accessors

    public function testTypedServiceAccessorsReturnTheSharedServices(): void
    {
        $app = App::instance();

        $this->assertSame($app->getService(Config::class), $app->config());
        $this->assertSame($app->getService(Router::class), $app->router());
        $this->assertSame($app->getService(UriGenerator::class), $app->uri());
        $this->assertSame($app->getService(Site::class), $app->site());
        $this->assertSame($app->getService(Request::class), $app->request());
        $this->assertSame($app->getService(Schemes::class), $app->schemes());
        $this->assertSame($app->getService(Translations::class), $app->translations());
        $this->assertSame($app->getService(Templates::class), $app->templates());
        $this->assertSame($app->getService(Users::class), $app->site()->content('users'));
        $this->assertSame($app->getService(Assets::class), $app->assets());
        $this->assertSame($app->getService(EventDispatcher::class), $app->events());
        $this->assertSame($app->getService(Plugins::class), $app->plugins());
    }

    #[BackupGlobals(true)]
    public function testTheTrustedProxiesAreReadFromTheConfiguration(): void
    {
        $configFile = App::instance()->rootPath() . '/site/config/system.yaml';
        $config = FileSystem::read($configFile);

        $this->setRequestGlobals('/');
        $_SERVER = ['REMOTE_ADDR' => '10.0.0.10', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5', 'HTTP_X_FORWARDED_PROTO' => 'https', ...$_SERVER];

        try {
            $this->reload();
            $this->assertSame('10.0.0.10', App::instance()->request()->ip());

            FileSystem::write($configFile, $config . "\ntrustedProxies: ['10.0.0.10']\n");
            $this->reload();
            $this->assertSame('203.0.113.5', App::instance()->request()->ip());
            $this->assertTrue(App::instance()->request()->isSecure());
        } finally {
            FileSystem::write($configFile, $config);
            $this->reload();
        }
    }

    public function testServicesCanBeCheckedByClass(): void
    {
        $app = App::instance();

        $this->assertTrue($app->hasService(Config::class));
        $this->assertFalse($app->hasService('config'));
        $this->assertFalse($app->hasService('nothing'));
        $this->assertFalse($app->hasService('Nothing\Like\This'));
    }

    public function testUnknownServicesAreRejected(): void
    {
        $this->expectException(ServiceNotFoundException::class);

        App::instance()->getService('nothing');
    }

    public function testTheApplicationAndTheContainerAreServices(): void
    {
        $app = App::instance();

        $this->assertSame($app, $app->getService(App::class));
        $this->assertInstanceOf(Container::class, $app->getService(Container::class));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function servicesProvider(): iterable
    {
        $definitions = [];
        $container = new class extends Container {
            /**
             * @return list<string>
             */
            public function names(): array
            {
                return array_keys($this->defined);
            }
        };
        /** @var list<class-string<ServiceProviderInterface>> */
        $serviceProviders = new ReflectionClassConstant(App::class, 'SERVICE_PROVIDERS')->getValue();

        foreach ($serviceProviders as $serviceProvider) {
            new $serviceProvider()->register($container);
        }

        foreach ($container->names() as $name) {
            $definitions[$name] = [$name];
        }

        yield from $definitions;
    }

    #[DataProvider('servicesProvider')]
    public function testEveryDeclaredServiceCanBeResolved(string $name): void
    {
        $this->assertIsObject(App::instance()->getService($name));
    }

    // Error handler

    public function testWarningsAreTurnedIntoExceptions(): void
    {
        $handler = $this->errorHandler();

        try {
            $handler(E_WARNING, 'Something happened', '/path/file.php', 12);
            $this->fail('Warnings must be converted to exceptions.');
        } catch (ErrorException $e) {
            $this->assertSame('Something happened', $e->getMessage());
            $this->assertSame(0, $e->getCode());
            $this->assertSame(E_WARNING, $e->getSeverity());
            $this->assertSame('/path/file.php', $e->getFile());
            $this->assertSame(12, $e->getLine());
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function severitiesProvider(): iterable
    {
        yield 'notice' => [E_NOTICE];
        yield 'warning' => [E_WARNING];
        yield 'user warning' => [E_USER_WARNING];
        yield 'user error' => [E_USER_ERROR];
    }

    #[DataProvider('severitiesProvider')]
    public function testEverySeverityExceptUserDeprecationsIsConverted(int $severity): void
    {
        $this->expectException(ErrorException::class);

        $this->errorHandler()($severity, 'message', 'file.php', 1);
    }

    public function testEngineDeprecationsAreConverted(): void
    {
        $handler = $this->errorHandler();
        $previous = error_reporting(E_ALL);

        try {
            $this->expectException(ErrorException::class);
            $handler(E_DEPRECATED, 'engine deprecation', 'file.php', 1);
        } finally {
            error_reporting($previous);
        }
    }

    public function testUserDeprecationsAreLeftToThePhpHandler(): void
    {
        $this->assertFalse($this->errorHandler()(E_USER_DEPRECATED, 'deprecated', 'file.php', 1));
    }

    public function testUserDeprecationsAreLoggedOnTheDeprecationsChannel(): void
    {
        $recordingHandler = new RecordingHandlerFixture();
        App::instance()->getService(LoggerManager::class)->addHandler($recordingHandler);

        $this->assertFalse($this->errorHandler()(E_USER_DEPRECATED, 'deprecated', 'file.php', 1));

        $this->assertCount(1, $recordingHandler->records);
        [, $level, $message, $context, $channel] = $recordingHandler->records[0];
        $this->assertSame('deprecations', $channel);
        $this->assertSame('notice', $level);
        $this->assertSame('deprecated', $message);
        $this->assertSame(['file' => 'file.php', 'line' => 1], $context);
    }

    public function testUserDeprecationsDoNotFailWhenTheyCannotBeLogged(): void
    {
        $handler = $this->createStub(HandlerInterface::class);
        $handler->method('handle')->willThrowException(new RuntimeException('Cannot write'));
        App::instance()->getService(LoggerManager::class)->addHandler($handler);

        try {
            $this->assertFalse($this->errorHandler()(E_USER_DEPRECATED, 'deprecated', 'file.php', 1));
        } finally {
            $this->reload();
        }
    }

    public function testSilencedUserDeprecationsAreNotLogged(): void
    {
        $recordingHandler = new RecordingHandlerFixture();
        App::instance()->getService(LoggerManager::class)->addHandler($recordingHandler);
        $handler = $this->errorHandler();
        $previous = error_reporting(0);

        try {
            $result = $handler(E_USER_DEPRECATED, 'silenced', 'file.php', 1);
        } finally {
            error_reporting($previous);
        }

        $this->assertFalse($result);
        $this->assertSame([], $recordingHandler->records);
    }

    public function testSilencedErrorsAreIgnored(): void
    {
        $handler = $this->errorHandler();
        $previous = error_reporting(0);

        try {
            $result = $handler(E_WARNING, 'silenced', 'file.php', 1);
        } finally {
            error_reporting($previous);
        }

        $this->assertFalse($result);
    }

    public function testErrorsOutsideTheErrorReportingLevelAreIgnored(): void
    {
        $handler = $this->errorHandler();
        $previous = error_reporting(E_ALL & ~E_NOTICE);

        try {
            $result = $handler(E_NOTICE, 'ignored', 'file.php', 1);
        } finally {
            error_reporting($previous);
        }

        $this->assertFalse($result);
    }

    public function testErrorsAreNotDisplayed(): void
    {
        $display = ini_set('display_errors', '1');

        try {
            $this->loadApplicationWithErrorHandler();

            $this->assertSame('0', ini_get('display_errors'));
        } finally {
            ini_set('display_errors', (string) $display);
        }
    }

    /**
     * @return callable(int, string, string, int): bool
     */
    private function errorHandler(): callable
    {
        self::$errorHandler ??= $this->loadApplicationWithErrorHandler();

        return self::$errorHandler;
    }

    /**
     * Install the error handler of the application, leaving the handlers as they were found
     *
     * @return callable(int, string, string, int): bool
     */
    private function loadApplicationWithErrorHandler(): callable
    {
        $before = set_error_handler(static fn(): bool => false);
        restore_error_handler();

        // The error handler is installed when the application runs
        new ReflectionMethod(App::class, 'loadErrorHandler')->invoke(App::instance());

        $handler = set_error_handler(static fn(): bool => false);
        restore_error_handler();

        restore_error_handler();

        $this->assertNotSame($before, $handler, 'The application must have installed its error handler');
        $this->assertIsCallable($handler);

        return $handler;
    }

    /**
     * Load again the application of the tests from the current globals
     */
    private function reload(): void
    {
        App::instance()->unload();
        App::instance()->load();
    }

    private function setRequestGlobals(string $uri): void
    {
        $_SERVER = [
            ...$_SERVER,
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI'    => $uri,
            'SCRIPT_NAME'    => '/index.php',
            'SERVER_NAME'    => 'localhost',
            'SERVER_PORT'    => '80',
            'HTTP_HOST'      => 'localhost',
        ];
        $_GET = $_POST = $_COOKIE = $_FILES = [];
    }
}
