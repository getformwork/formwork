<?php

namespace Formwork\Plugins;

use Formwork\Assets\Assets;
use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\Dynamic\DynamicFieldVars;
use Formwork\Plugins\Controllers\AssetsController;
use Formwork\Plugins\Events\PluginsInitializedEvent;
use Formwork\Plugins\Exceptions\PluginInitializationException;
use Formwork\Router\Router;
use Formwork\Router\UriGenerator;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Translations\Translations;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use Formwork\View\ViewFactory;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Keeps track of the installed plugins and initializes the enabled ones
 *
 * @since 2.3.0
 */
class Plugins extends PluginCollection
{
    /**
     * Names of the registered plugins
     *
     * @var array<string, true>
     */
    private array $registered = [];

    public function __construct(
        private readonly Config $config,
        private readonly PluginFactory $pluginFactory,
        private readonly EventDispatcher $events,
        private readonly Container $container,
    ) {}

    /**
     * Load a plugin
     *
     * @throws InvalidArgumentException If another plugin has the same name
     * @throws RuntimeException         If the plugin class file or class is not found
     */
    public function load(string $name, string $path): void
    {
        if (($plugin = $this->get($name)) !== null) {
            throw new InvalidArgumentException(sprintf('Plugin name "%s" is already used by "%s"', $name, $plugin->path()));
        }

        $plugin = $this->pluginFactory->make($path);
        $this->data[$name] = $plugin;
    }

    /**
     * Load the plugins from a path
     */
    public function loadFromPath(string $path): void
    {
        foreach (FileSystem::listDirectories($path) as $directory) {
            $this->load(Str::toCamelCase($directory), FileSystem::joinPaths($path, $directory));
        }
    }

    /**
     * Initialize a plugin from its name, registering and booting it
     *
     * @throws InvalidArgumentException      If the plugin name is invalid
     * @throws PluginInitializationException If the plugin autoload or initialization fails
     */
    public function initialize(string $name): void
    {
        $this->register($name);
        $this->boot($name);
    }

    /**
     * Register all enabled plugins
     *
     * @throws UnexpectedValueException      If a plugin name is not a string
     * @throws PluginInitializationException If the plugin autoload or registration fails
     *
     * @since 3.0.0
     */
    public function registerEnabled(): void
    {
        foreach ($this->keys() as $name) {
            if (!is_string($name)) {
                throw new UnexpectedValueException('Unexpected non-string plugin name');
            }

            if ($this->config->getBool("plugins.{$name}.enabled", false)) {
                $this->register($name);
            }
        }
    }

    /**
     * Boot all registered plugins
     *
     * @throws PluginInitializationException If the plugin boot fails
     *
     * @since 3.0.0
     */
    public function bootEnabled(): void
    {
        foreach (array_keys($this->registered) as $name) {
            $this->boot($name);
        }

        $this->events->dispatch(new PluginsInitializedEvent($this));
    }

    /**
     * Load the routes that the initialized plugins define in a file of their `routes` directory
     *
     * @since 3.0.0
     */
    public function loadRoutes(Router $router, string $name, ?string $prefix = null): void
    {
        foreach ($this->data as $plugin) {
            if ($plugin->isInitialized() && FileSystem::isFile($path = FileSystem::joinPaths($plugin->path(), 'routes', "{$name}.php"), assertExists: false)) {
                $router->loadFromFile($path, $prefix);
            }
        }
    }

    /**
     * Load the config and the resources of a plugin and define its services
     *
     * @throws InvalidArgumentException      If the plugin name is invalid
     * @throws PluginInitializationException If the plugin autoload or registration fails
     */
    private function register(string $name): void
    {
        if (($plugin = $this->get($name)) === null) {
            throw new InvalidArgumentException(sprintf('Invalid plugin "%s"', $name));
        }

        if (isset($this->registered[$name])) {
            return;
        }

        try {
            if ($autoload = $plugin->autoload()) {
                // Requiring vendor/autoload.php always prepends the autoloader to the stack,
                // so we need to unregister and re-register without prepending
                $autoload->unregister();
                $autoload->register(prepend: false);
            }
        } catch (Throwable $e) {
            throw new PluginInitializationException(sprintf('Failed autoload for plugin "%s"', $name), $e->getCode(), previous: $e);
        }

        try {
            $this->loadConfig($plugin);
            $this->loadResources($plugin);
            $plugin->register($this->container);
        } catch (Throwable $e) {
            throw new PluginInitializationException(sprintf('Failed initialization for plugin "%s"', $name), $e->getCode(), previous: $e);
        }

        $this->registered[$name] = true;
    }

    /**
     * Add the event listeners of a registered plugin and boot it
     *
     * @throws PluginInitializationException If the plugin boot fails
     */
    private function boot(string $name): void
    {
        /** @var Plugin $plugin */
        $plugin = $this->get($name);

        if ($plugin->isInitialized()) {
            return;
        }

        try {
            foreach ($plugin->getEventListeners() as $eventName => $eventListener) {
                $this->events->on($eventName, $plugin->{$eventListener}(...));
            }

            $plugin->initialize();
        } catch (Throwable $e) {
            throw new PluginInitializationException(sprintf('Failed initialization for plugin "%s"', $name), $e->getCode(), previous: $e);
        }
    }

    /**
     * Load the defaults of the plugin manifest into the config
     */
    private function loadConfig(Plugin $plugin): void
    {
        $key = "plugins.{$plugin->name()}";

        $this->config->set($key, Arr::extend($plugin->defaultConfig(), $this->config->getArray($key, [])));
    }

    /**
     * Load the resources from the directories of the plugin, when the services using them are resolved
     */
    private function loadResources(Plugin $plugin): void
    {
        if (FileSystem::isDirectory($schemesPath = FileSystem::joinPaths($plugin->path(), 'schemes'), assertExists: false)) {
            $this->container->onResolved(Schemes::class, static fn(Schemes $schemes) => $schemes->loadFromPath($schemesPath));
        }

        if (FileSystem::isFile($varsPath = FileSystem::joinPaths($plugin->path(), 'config/fields/dynamic/vars.php'), assertExists: false)) {
            $this->container->onResolved(DynamicFieldVars::class, static fn(DynamicFieldVars $dynamicFieldVars) => $dynamicFieldVars->add(require $varsPath));
        }

        if (FileSystem::isDirectory($translationsPath = FileSystem::joinPaths($plugin->path(), 'translations'), assertExists: false)) {
            $this->container->onResolved(Translations::class, static fn(Translations $translations) => $translations->loadFromPath($translationsPath));
        }

        if (FileSystem::isDirectory($viewsPath = FileSystem::joinPaths($plugin->path(), 'views'), assertExists: false)) {
            $this->container->onResolved(ViewFactory::class, static fn(ViewFactory $viewFactory) => $viewFactory->setResolutionPaths([$plugin->namespace() => $viewsPath]));
        }

        if (FileSystem::isDirectory($assetsPath = FileSystem::joinPaths($plugin->path(), 'assets'), assertExists: false)) {
            $this->container->onResolved(Assets::class, static fn(Assets $assets, UriGenerator $uriGenerator) => $assets->setResolutionPaths([
                $plugin->namespace() => [
                    'path' => $assetsPath,
                    'uri'  => $uriGenerator->path("/plugins/{$plugin->id()}/assets"),
                ],
            ]));

            $this->container->onResolved(Router::class, static fn(Router $router) => $router
                ->addRoute("{$plugin->namespace()}.assets", "/plugins/{$plugin->id()}/assets/{type:alpha}/{file:all}/")
                ->methods('GET')
                ->action(AssetsController::class . '@asset')
                ->actionParameters(['plugin' => $plugin]));
        }
    }
}
