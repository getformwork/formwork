<?php

namespace Formwork\Tests\Unit\Panel\Controllers;

use Formwork\App;
use Formwork\Collections\AbstractCollection;
use Formwork\Events\EventDispatcher;
use Formwork\Http\JsonResponse;
use Formwork\Http\RedirectResponse;
use Formwork\Http\ResponseStatus;
use Formwork\Panel\Controllers\PluginsController;
use Formwork\Parsers\Yaml;
use Formwork\Plugins\Events\PluginDisabledEvent;
use Formwork\Plugins\Events\PluginEnabledEvent;
use Formwork\Plugins\Events\PluginOptionsSavedEvent;
use Formwork\Plugins\Plugin;
use Formwork\Plugins\PluginFactory;
use Formwork\Plugins\Plugins;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Panel\BuildsPanelControllers;
use Formwork\Tests\Unit\Panel\ProvidesFormSaveCases;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(PluginsController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PluginsControllerTest extends TestCase
{
    use BuildsPanelControllers;
    use ProvidesFormSaveCases;

    /**
     * @var list<string>
     */
    private array $loadedPlugins = [];

    /**
     * @var array<string, Plugin>|null
     */
    private ?array $originalPlugins = null;

    protected function tearDown(): void
    {
        if ($this->originalPlugins !== null) {
            new ReflectionProperty(AbstractCollection::class, 'data')->setValue(App::instance()->plugins(), $this->originalPlugins);
            $this->originalPlugins = null;
        }

        foreach ($this->loadedPlugins as $id) {
            if (FileSystem::exists($this->configFile($id))) {
                FileSystem::delete($this->configFile($id));
            }
        }

        $this->loadedPlugins = [];

        $this->closePanelSession();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $existingOptions
     * @param array<string, mixed> $formData
     * @param array<string, mixed> $expected
     */
    #[DataProvider('formSaveProvider')]
    public function testUpdatingPluginOptionsSavesOnlyOverridesAndReplacesArrays(array $existingOptions, array $formData, array $expected): void
    {
        $pluginDefaults = self::formSaveDefaults();

        $app = App::instance();
        $pluginId = 'panel-options-data-provider';
        $pluginPath = TESTS_TMP_PATH . '/plugins/' . $pluginId;
        $outputPath = $app->rootPath() . "/site/config/plugins/{$pluginId}.yaml";
        $originalOutput = FileSystem::isFile($outputPath, assertExists: false)
            ? FileSystem::read($outputPath)
            : null;

        FileSystem::createDirectory($pluginPath, recursive: true);
        Yaml::encodeToFile(['config' => $pluginDefaults], $pluginPath . '/plugin.yaml');

        try {
            $app->schemes();
            $plugin = new Plugin($pluginPath, $app);
            Yaml::encodeToFile($existingOptions, $outputPath);
            $controller = $this->makeController(PluginsController::class);
            $reflectionMethod = new ReflectionMethod($controller, 'updatePluginsOptions');
            $reflectionMethod->invoke($controller, $plugin, $formData);

            $this->assertSame($expected, Yaml::parseFile($outputPath));
        } finally {
            if ($originalOutput === null) {
                if (is_file($outputPath)) {
                    FileSystem::delete($outputPath);
                }
            } else {
                FileSystem::write($outputPath, $originalOutput);
            }

            FileSystem::deleteDirectory($pluginPath, recursive: true);
            $this->closePanelSession();
        }
    }

    public function testUnknownPluginsAreNotFound(): void
    {
        $response = $this->controller()->plugin(new RouteParams(['id' => 'missing']), App::instance()->plugins());

        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    public function testInvalidPluginOptionsAreNotSaved(): void
    {
        $this->loadPlugins();

        $response = $this->controller(input: ['message' => ''], server: ['REQUEST_METHOD' => 'POST'])->plugin(new RouteParams(['id' => 'alpha']), App::instance()->plugins());

        $this->assertSame(ResponseStatus::UnprocessableEntity, $response->status());
        $this->assertFileDoesNotExist($this->configFile('alpha'));
    }

    public function testValidPluginOptionsAreSaved(): void
    {
        $this->loadPlugins();

        $response = $this->controller(input: ['message' => 'Hello'], server: ['REQUEST_METHOD' => 'POST'])->plugin(new RouteParams(['id' => 'alpha']), App::instance()->plugins());

        $this->assertInstanceOf(RedirectResponse::class, $response, $response->content());
        $this->assertSame('Hello', Yaml::parseFile($this->configFile('alpha'))['message']);
    }

    public function testSavedPluginOptionsDispatchAnEvent(): void
    {
        $this->loadPlugins();
        $events = new EventDispatcher();
        $dispatched = [];
        $events->on('pluginOptionsSaved', function (PluginOptionsSavedEvent $event) use (&$dispatched): void {
            $dispatched[] = [$event->plugin()->name(), $event->options()['message']];
        });

        $this->controller(input: ['message' => 'Hello'], server: ['REQUEST_METHOD' => 'POST'], services: [EventDispatcher::class => $events])->plugin(new RouteParams(['id' => 'alpha']), App::instance()->plugins());

        $this->assertSame([['alpha', 'Hello']], $dispatched);
    }

    public function testInterpolationSequencesInPluginOptionsAreSavedEscaped(): void
    {
        $this->loadPlugins();

        $this->controller(input: ['message' => 'Hello ${name}'], server: ['REQUEST_METHOD' => 'POST'])->plugin(new RouteParams(['id' => 'alpha']), App::instance()->plugins());

        $this->assertSame('Hello \${name}', Yaml::parseFile($this->configFile('alpha'))['message']);
    }

    public function testReferencesInTheConfigFileAreRetained(): void
    {
        $this->loadPlugins();
        Yaml::encodeToFile(['config' => ['path' => '${%ROOT_PATH%}/alpha', 'message' => 'Hi']], TESTS_TMP_PATH . '/plugins/alpha/plugin.yaml');
        Yaml::encodeToFile(['cache' => '${%ROOT_PATH%}/cache/alpha'], $this->configFile('alpha'));

        $this->controller(input: ['message' => 'Hello', 'enabled' => '1'], server: ['REQUEST_METHOD' => 'POST'])->plugin(new RouteParams(['id' => 'alpha']), App::instance()->plugins());

        $this->assertSame(['cache' => '${%ROOT_PATH%}/cache/alpha', 'enabled' => true, 'message' => 'Hello'], Yaml::parseFile($this->configFile('alpha')));
    }

    public function testDefaultsAreValidatedWhenPluginsAreEnabled(): void
    {
        // Without a default the message is missing, and the plugin cannot be enabled
        $this->loadPlugins();
        Yaml::encodeToFile(['config' => ['message' => 'Hi']], TESTS_TMP_PATH . '/plugins/alpha/plugin.yaml');

        $response = $this->controller()->enable(new RouteParams(['id' => 'alpha']), App::instance()->plugins());

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertSame(['enabled' => true], Yaml::parseFile($this->configFile('alpha')));
    }

    public function testUnknownPluginsCannotBeEnabled(): void
    {
        $response = $this->controller()->enable(new RouteParams(['id' => 'missing']), App::instance()->plugins());

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    public function testPluginsWithInvalidOptionsCannotBeEnabled(): void
    {
        $this->loadPlugins();

        $response = $this->controller()->enable(new RouteParams(['id' => 'alpha']), App::instance()->plugins());

        $this->assertSame(ResponseStatus::UnprocessableEntity, $response->status());
        $this->assertFileDoesNotExist($this->configFile('alpha'));
    }

    public function testPluginsCanBeEnabled(): void
    {
        $this->loadPlugins();

        $response = $this->controller()->enable(new RouteParams(['id' => 'beta']), App::instance()->plugins());

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertTrue(Yaml::parseFile($this->configFile('beta'))['enabled']);
    }

    public function testEnabledAndDisabledPluginsReceiveTheirEvents(): void
    {
        $this->loadPlugins();
        $events = new EventDispatcher();
        $plugin = new class (TESTS_TMP_PATH . '/plugins/beta', App::instance()) extends Plugin {
            /**
             * @var list<string>
             */
            public array $events = [];

            public function onPluginEnabled(PluginEnabledEvent $event): void
            {
                $this->events[] = $event->name();
            }

            public function onPluginDisabled(PluginDisabledEvent $event): void
            {
                $this->events[] = $event->name();
            }
        };
        $plugins = new Plugins(App::instance()->config(), App::instance()->getService(PluginFactory::class), $events, App::instance()->getService(Container::class));
        new ReflectionProperty(AbstractCollection::class, 'data')->setValue($plugins, ['beta' => $plugin]);

        $this->controller(services: [EventDispatcher::class => $events])->enable(new RouteParams(['id' => 'beta']), $plugins);
        $this->controller(services: [EventDispatcher::class => $events])->disable(new RouteParams(['id' => 'beta']), $plugins);

        $this->assertSame(['pluginEnabled', 'pluginDisabled'], $plugin->events);
    }

    public function testPluginsFailingToInitializeAreDisabledAgain(): void
    {
        $this->loadPlugins();

        $response = $this->controller()->enable(new RouteParams(['id' => 'delta']), App::instance()->plugins());

        $this->assertSame(ResponseStatus::InternalServerError, $response->status());
        $this->assertFalse(Yaml::parseFile($this->configFile('delta'))['enabled']);
    }

    public function testConfigDirectoryIsCreatedWhenMissing(): void
    {
        $this->loadPlugins();

        $configPath = App::instance()->rootPath() . '/site/config/plugins';
        $movedPath = TESTS_TMP_PATH . '/config-plugins';
        rename($configPath, $movedPath);

        try {
            $this->controller()->enable(new RouteParams(['id' => 'beta']), App::instance()->plugins());

            $this->assertFileExists($this->configFile('beta'));
        } finally {
            FileSystem::delete($configPath, recursive: true);
            rename($movedPath, $configPath);
        }
    }

    public function testUnknownPluginsCannotBeDisabled(): void
    {
        $response = $this->controller()->disable(new RouteParams(['id' => 'missing']), App::instance()->plugins());

        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    public function testPluginsCanBeDisabled(): void
    {
        $this->loadPlugins();

        $response = $this->controller()->disable(new RouteParams(['id' => 'beta']), App::instance()->plugins());

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertFalse(Yaml::parseFile($this->configFile('beta'))['enabled']);
    }

    public function testPluginsPageIsNotFoundWithoutPlugins(): void
    {
        $this->assertOutcome(['status' => 404], $this->controller()->index());
    }

    public function testPagesAreDisplayed(): void
    {
        $this->loadPlugins();

        $this->assertOutcome(['status' => 200], $this->controller()->index());
        $this->assertOutcome(['status' => 200], $this->controller(server: ['REQUEST_METHOD' => 'GET'])->plugin(new RouteParams(['id' => 'beta']), App::instance()->plugins()));
    }

    /**
     * Load some plugins in the plugins of the application, they are removed after the test
     */
    private function loadPlugins(): void
    {
        $plugins = App::instance()->plugins();
        $data = new ReflectionProperty(AbstractCollection::class, 'data');
        $this->originalPlugins = $data->getValue($plugins);
        $loaded = $this->originalPlugins;

        foreach (['alpha' => 'Alpha plugin', 'beta' => 'Beta plugin', 'gamma' => 'Gamma plugin', 'delta' => 'Delta plugin'] as $id => $title) {
            $path = TESTS_TMP_PATH . "/plugins/{$id}";

            FileSystem::createDirectory($path, recursive: true);
            Yaml::encodeToFile(['title' => $title, 'version' => '1.0.0'], $path . '/plugin.yaml');

            if ($id === 'alpha') {
                FileSystem::createDirectory($path . '/schemes/plugins', recursive: true);
                Yaml::encodeToFile(['title' => $title, 'extend' => 'plugins.plugin', 'fields' => ['message' => ['type' => 'text', 'label' => 'Message', 'required' => true]]], $path . '/schemes/plugins/alpha.yaml');
            }

            // The delta plugin fails to initialize
            $loaded[$id] = $id === 'delta'
                ? new class ($path, App::instance()) extends Plugin {
                    public function register(Container $container): void
                    {
                        throw new RuntimeException('Cannot register the services');
                    }
                }
            : new Plugin($path, App::instance());
            $this->loadedPlugins[] = $id;
        }

        // The collection is immutable, so the plugins are replaced directly
        $data->setValue($plugins, $loaded);
    }

    private function configFile(string $id): string
    {
        return App::instance()->rootPath() . "/site/config/plugins/{$id}.yaml";
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $server
     * @param array<string, object> $services
     */
    private function controller(array $input = [], array $server = [], array $services = []): PluginsController
    {
        return $this->makeController(PluginsController::class, input: $input, services: $services, server: $server);
    }
}
