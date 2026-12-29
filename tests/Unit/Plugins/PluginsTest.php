<?php

namespace Formwork\Tests\Unit\Plugins;

use ArrayObject;
use Composer\Autoload\ClassLoader;
use Formwork\App;
use Formwork\Assets\Assets;
use Formwork\Config\Config;
use Formwork\Events\Event;
use Formwork\Events\EventDispatcher;
use Formwork\Events\ListenerProvider;
use Formwork\Fields\Dynamic\DynamicFieldVars;
use Formwork\Plugins\Events\PluginsInitializedEvent;
use Formwork\Plugins\Exceptions\PluginInitializationException;
use Formwork\Plugins\Plugin;
use Formwork\Plugins\PluginFactory;
use Formwork\Plugins\Plugins;
use Formwork\Router\Router;
use Formwork\Router\UriGenerator;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use Formwork\View\ViewFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(Plugins::class)]
#[CoversClass(Plugin::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PluginsTest extends TestCase
{
    use BuildsPlugins;

    /**
     * Calls made by the plugins
     *
     * @var list<string>
     */
    public static array $calls = [];

    private Container $container;

    private Config $config;

    private EventDispatcher $dispatcher;

    private Plugins $plugins;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlugins();

        $this->container = new Container();
        $this->container->define(Container::class, $this->container);
        $this->container->define(App::class, App::instance());

        $this->config = new Config(['plugins' => []], resolved: true);
        $this->dispatcher = new EventDispatcher(new ListenerProvider());
        $this->plugins = new Plugins($this->config, new PluginFactory($this->container), $this->dispatcher, $this->container);
    }

    public function testPluginsAreLoadedByName(): void
    {
        $this->plugins->load('loadOne', $this->makePluginDirectory('load-one'));

        $this->assertInstanceOf(Plugin::class, $this->plugins->get('loadOne'));
        $this->assertSame(['loadOne'], $this->plugins->keys());
    }

    public function testPluginsWithTheSameNameAreRejected(): void
    {
        // Both ids have the same camel cased name, which is the key of their config
        $this->plugins->load('same1', $path = $this->makePluginDirectory('same-1'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(sprintf('Plugin name "same1" is already used by "%s"', $path));

        $this->plugins->load('same1', $this->makePluginDirectory('same1'));
    }

    public function testLoadingFromAPathUsesCamelCasedDirectoryNames(): void
    {
        $this->makePluginDirectory('path-alpha');
        $this->makePluginDirectory('path-beta');
        FileSystem::write($this->pluginsPath . '/README.md', 'Plugins of the site');

        $this->plugins->loadFromPath($this->pluginsPath);

        $this->assertEqualsCanonicalizing(['pathAlpha', 'pathBeta'], $this->plugins->keys());
    }

    public function testLoadingFromAnEmptyPathLoadsNothing(): void
    {
        $this->plugins->loadFromPath($this->pluginsPath);

        $this->assertCount(0, $this->plugins);
    }

    public function testInvalidPluginsAreReportedWhenLoading(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Plugin class file');

        $this->plugins->load('missing', $this->pluginsPath . '/missing');
    }

    public function testInitializingAnUnknownPluginIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid plugin "ghost"');

        $this->plugins->initialize('ghost');
    }

    public function testInitializationRunsThePluginAndRegistersItsListeners(): void
    {
        $this->plugins->load('listenA', $this->makePluginDirectory('listen-a', <<<'PHP'
                public static array $received = [];

                public function onCustomEvent(\Formwork\Events\Event $event): void
                {
                    self::$received[] = $event->name();
                }
            PHP));

        $this->plugins->initialize('listenA');
        $this->dispatcher->dispatch(new Event('customEvent', []));

        $plugin = $this->plugins->get('listenA');
        $this->assertTrue($plugin?->isInitialized());
        $this->assertSame(['customEvent'], new ReflectionProperty($plugin, 'received')->getValue());
    }

    public function testInitializingAPluginTwiceDoesNotRegisterItsListenersTwice(): void
    {
        $this->plugins->load('listenB', $this->makePluginDirectory('listen-b', <<<'PHP'
                public static int $calls = 0;

                public function onCustomEvent(\Formwork\Events\Event $event): void
                {
                    ++self::$calls;
                }
            PHP));

        $this->plugins->initialize('listenB');
        $this->plugins->initialize('listenB');
        $this->dispatcher->dispatch(new Event('customEvent', []));

        $plugin = $this->plugins->get('listenB');
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(1, new ReflectionProperty($plugin, 'calls')->getValue());
    }

    public function testPluginInitializationErrorsPropagate(): void
    {
        $this->plugins->load('brokenInit', $this->makePluginDirectory('broken-init', '', ['plugin.yaml' => "unknown: true\n"]));

        $this->expectException(PluginInitializationException::class);

        $this->plugins->initialize('brokenInit');
    }

    public function testAutoloadFailuresAreWrapped(): void
    {
        $this->plugins->load('badAutoload', $this->makePluginDirectory('bad-autoload', <<<'PHP'
                public function autoload(): ?\Composer\Autoload\ClassLoader
                {
                    throw new \RuntimeException('cannot autoload');
                }
            PHP));

        $pluginInitializationException = $this->captureException(PluginInitializationException::class, fn() => $this->plugins->initialize('badAutoload'));
        $this->assertStringContainsString('Failed autoload for plugin "badAutoload"', $pluginInitializationException->getMessage());
        $this->assertSame('cannot autoload', $pluginInitializationException->getPrevious()?->getMessage());
    }

    public function testAutoloadersOfPluginsAreRegisteredAfterTheOtherOnes(): void
    {
        // Requiring the `vendor/autoload.php` file of a plugin prepends its autoloader
        $this->plugins->load('appendedAutoload', $this->makePluginDirectory('appended-autoload', <<<'PHP'
                public static ?\Composer\Autoload\ClassLoader $classLoader = null;

                public function autoload(): ?\Composer\Autoload\ClassLoader
                {
                    self::$classLoader ??= new \Composer\Autoload\ClassLoader();
                    self::$classLoader->register(prepend: true);

                    return self::$classLoader;
                }
            PHP));

        $this->plugins->initialize('appendedAutoload');

        // The class of the plugin is declared only when the plugin is loaded
        $className = 'Formwork\Plugins\AppendedAutoloadPlugin';
        /** @var ClassLoader */
        $classLoader = $className::$classLoader;

        try {
            $autoloaders = spl_autoload_functions();
            $this->assertSame([$classLoader, 'loadClass'], end($autoloaders));
        } finally {
            $classLoader->unregister();
        }
    }

    public function testOnlyEnabledPluginsAreInitialized(): void
    {
        $this->plugins->load('enabledOne', $this->makePluginDirectory('enabledone'));
        $this->plugins->load('disabledOne', $this->makePluginDirectory('disabledone'));
        $this->plugins->load('implicitOne', $this->makePluginDirectory('implicitone'));
        $this->config->set('plugins.enabledOne.enabled', true);
        $this->config->set('plugins.disabledOne.enabled', false);

        $this->plugins->registerEnabled();
        $this->plugins->bootEnabled();

        $this->assertTrue($this->plugins->get('enabledOne')?->isInitialized());
        $this->assertFalse($this->plugins->get('disabledOne')?->isInitialized());
        $this->assertFalse($this->plugins->get('implicitOne')?->isInitialized());
    }

    public function testInitializedEventIsAlwaysDispatched(): void
    {
        $received = null;
        $this->dispatcher->on('pluginsInitialized', function (PluginsInitializedEvent $pluginsInitializedEvent) use (&$received): void {
            $received = $pluginsInitializedEvent->plugins();
        });

        $this->plugins->registerEnabled();
        $this->plugins->bootEnabled();

        $this->assertSame($this->plugins, $received);
    }

    public function testPluginsAreBootedAfterAllOfThemAreRegistered(): void
    {
        $body = <<<'PHP'
                public function register(\Formwork\Services\Container $container): void
                {
                    \Formwork\Tests\Unit\Plugins\PluginsTest::$calls[] = 'register ' . $this->id();
                    $container->define('demo.' . $this->id(), $this);
                }

                public function boot(\Formwork\App $app): void
                {
                    \Formwork\Tests\Unit\Plugins\PluginsTest::$calls[] = 'boot ' . $this->id();
                }
            PHP;

        foreach (['ordera', 'orderb'] as $id) {
            $this->plugins->load($id, $this->makePluginDirectory($id, $body));
            $this->config->set("plugins.{$id}.enabled", true);
        }

        self::$calls = [];
        $this->plugins->registerEnabled();
        $this->assertFalse($this->plugins->get('ordera')?->isInitialized());

        $this->plugins->bootEnabled();

        $this->assertSame(['register ordera', 'register orderb', 'boot ordera', 'boot orderb'], self::$calls);
        $this->assertSame($this->plugins->get('ordera'), $this->container->get('demo.ordera'));
    }

    public function testBootErrorsAreWrapped(): void
    {
        $this->plugins->load('brokenBoot', $this->makePluginDirectory('broken-boot', <<<'PHP'
                public function boot(\Formwork\App $app): void
                {
                    throw new \RuntimeException('cannot boot');
                }
            PHP));

        $pluginInitializationException = $this->captureException(PluginInitializationException::class, fn() => $this->plugins->initialize('brokenBoot'));

        $this->assertStringContainsString('brokenBoot', $pluginInitializationException->getMessage());
        $this->assertSame('cannot boot', $pluginInitializationException->getPrevious()?->getMessage());
        $this->assertFalse($this->plugins->get('brokenBoot')?->isInitialized());
    }

    public function testManifestConfigIsLoadedAsDefaults(): void
    {
        $this->plugins->load('configHyphen', $this->makePluginDirectory('config-hyphen', files: ['plugin.yaml' => "config:\n  greeting: default\n  nested:\n    a: 1\n"]));
        $this->config->set('plugins.configHyphen.greeting', 'custom');

        $this->plugins->initialize('configHyphen');

        // The user config wins, and the defaults live under the same key as "enabled"
        $this->assertSame('custom', $this->config->get('plugins.configHyphen.greeting'));
        $this->assertSame(1, $this->config->get('plugins.configHyphen.nested.a'));
    }

    public function testNestedDefaultsAreMergedAndTheirReferencesResolved(): void
    {
        $this->plugins->load('configNested', $this->makePluginDirectory('config-nested', files: ['plugin.yaml' => <<<'YAML'
            config:
                path: '${%ROOT_PATH%}/demo'
                literal: '\${value}'
                cleanup:
                    probability: 5
                    ttl: 86400
                ignore: [cache/*]
            YAML]));
        $this->config->set('plugins.configNested', ['cleanup' => ['ttl' => 10], 'ignore' => ['logs/*']]);

        $this->plugins->initialize('configNested');

        $this->assertEquals([
            'path'    => App::instance()->rootPath() . '/demo',
            'literal' => '${value}',
            'cleanup' => ['probability' => 5, 'ttl' => 10],
            'ignore'  => ['cache/*', 'logs/*'],
        ], $this->config->get('plugins.configNested'));
    }

    public function testManifestConfigIsAvailableWhenRegistering(): void
    {
        $this->plugins->load('configRegister', $this->makePluginDirectory('config-register', <<<'PHP'
                public function register(\Formwork\Services\Container $container): void
                {
                    $container->define('demo.greeting', new \ArrayObject([$container->get(\Formwork\Config\Config::class)->get('plugins.configRegister.greeting')]));
                }
            PHP, ['plugin.yaml' => "config:\n  greeting: hi\n"]));
        $this->container->define(Config::class, $this->config);

        $this->plugins->initialize('configRegister');

        $this->assertEquals(new ArrayObject(['hi']), $this->container->get('demo.greeting'));
    }

    public function testResourcesAreLoadedWhenTheServicesUsingThemAreResolved(): void
    {
        $path = $this->makePluginDirectory('resources-demo', files: [
            'schemes/plugins/resources-demo.yaml' => "title: Resources\n",
            'translations/en.yaml'                => "resources-demo.greeting: Hello\n",
            'views/view.php'                      => 'View',
            'assets/css/style.css'                => 'body {}',
            'config/fields/dynamic/vars.php'      => "<?php\n\nreturn fn() => ['resourcesDemo' => ['answer' => 42]];\n",
        ]);
        $this->plugins->load('resourcesDemo', $path);

        $schemes = $this->createMock(Schemes::class);
        $schemes->expects($this->once())->method('loadFromPath')->with("{$path}/schemes");
        $translations = $this->createMock(Translations::class);
        $translations->expects($this->once())->method('loadFromPath')->with("{$path}/translations");
        $viewFactory = $this->createMock(ViewFactory::class);
        $viewFactory->expects($this->once())->method('setResolutionPaths')->with(['plugin:resources-demo' => "{$path}/views"]);

        $this->container->define(Schemes::class, $schemes);
        $this->container->define(Translations::class, $translations);
        $this->container->define(ViewFactory::class, $viewFactory);
        $this->container->define(Assets::class);
        $this->container->define(DynamicFieldVars::class);
        $this->container->define(UriGenerator::class, App::instance()->uri());
        $this->container->define(Router::class, $router = $this->router());

        $this->plugins->initialize('resourcesDemo');

        $this->assertFalse($router->routes()->has('plugin:resources-demo.assets'), 'Initializing a plugin should not resolve the services');

        foreach ([Schemes::class, Translations::class, ViewFactory::class, Router::class] as $service) {
            $this->container->get($service);
        }

        $asset = $this->container->get(Assets::class)->get('@plugin:resources-demo/css/style.css');

        $this->assertStringEndsWith('/plugins/resources-demo/assets/css/style.css', $asset->uri());
        $this->assertSame('body {}', $asset->content());
        $this->assertSame(['resourcesDemo' => ['answer' => 42]], $this->container->get(DynamicFieldVars::class)->all());
        $this->assertTrue($router->routes()->has('plugin:resources-demo.assets'));
    }

    public function testOnlyInitializedPluginsAddTheirRoutes(): void
    {
        foreach (['routesOn' => 'routes-on', 'routesOff' => 'routes-off'] as $name => $id) {
            $this->plugins->load($name, $this->makePluginDirectory($id, files: ['routes/site.php' => "<?php\n\nreturn ['routes' => ['{$id}' => ['path' => '/{$id}/', 'action' => fn() => null]]];\n"]));
        }
        $this->plugins->initialize('routesOn');
        $router = $this->router();

        $this->plugins->loadRoutes($router, 'panel', '/panel/');
        $this->assertCount(0, $router->routes());

        $this->plugins->loadRoutes($router, 'site');
        $this->assertSame(['routes-on'], $router->routes()->keys());
    }

    private function router(): Router
    {
        return new Router($this->container, App::instance()->request(), $this->dispatcher);
    }
}
