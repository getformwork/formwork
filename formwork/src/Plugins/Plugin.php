<?php

namespace Formwork\Plugins;

use Composer\Autoload\ClassLoader;
use Formwork\Cms\App;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Fields\Dynamic\DynamicFieldVars;
use Formwork\Parsers\Yaml;
use Formwork\Plugins\Controllers\AssetsController;
use Formwork\Plugins\Exceptions\PluginInitializationException;
use Formwork\Schemes\Scheme;
use Formwork\Services\Container;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use Formwork\View\ViewFactory;
use InvalidArgumentException;
use ReflectionMethod;
use Throwable;

/**
 * @since 2.3.0
 */
class Plugin implements Arrayable
{
    /**
     * Plugin id
     */
    protected string $id;

    /**
     * Whether the plugin has been initialized
     */
    protected bool $initialized = false;

    /**
     * Plugin scheme
     */
    protected Scheme $scheme;

    /**
     * Plugin manifest
     */
    protected PluginManifest $manifest;

    final public function __construct(
        protected string $path,
        private Container $container,
        protected App $app,
    ) {
        $this->id = basename($this->path);

        if ($this->id === 'plugin') {
            throw new InvalidArgumentException('Invalid plugin id "plugin". The plugin id "plugin" is reserved.');
        }

        if (!preg_match('/^[a-z0-9-]+$/D', $this->id)) {
            throw new InvalidArgumentException(sprintf('Invalid plugin id "%s". Plugin ids can only contain lowercase letters, numbers and hyphens.', $this->id));
        }
    }

    /**
     * Get the plugin path
     */
    final public function path(): string
    {
        return $this->path;
    }

    /**
     * Get the plugin ID
     */
    final public function id(): string
    {
        return $this->id;
    }

    /**
     * Get the plugin name
     */
    final public function name(): string
    {
        return Str::toCamelCase($this->id());
    }

    /**
     * Get the plugin namespace
     */
    final public function namespace(): string
    {
        return "plugin:{$this->id()}";
    }

    /**
     * Get the plugin scheme
     *
     * @since 2.4.0
     */
    final public function scheme(): Scheme
    {
        if (isset($this->scheme)) {
            return $this->scheme;
        }

        $schemes = $this->app->schemes();

        if ($schemes->has("plugins.{$this->id}")) {
            $scheme = $schemes->get("plugins.{$this->id}");
        } else {
            // Try to load scheme from plugin path
            $path = FileSystem::joinPaths($this->path(), "schemes/plugins/{$this->id}.yaml");

            if (FileSystem::exists($path)) {
                $schemes->load("plugins.{$this->id}", $path);
                $scheme = $schemes->get("plugins.{$this->id}");
            }
        }

        // Require that the scheme extends the base plugin scheme,
        // so that the `enabled` field is always present
        if (isset($scheme) && !$scheme->extendsScheme('plugins.plugin')) {
            // @phpstan-ignore argument.type
            $scheme->extendWith($schemes->get('plugins.plugin')->toArray());
        }

        return $this->scheme = $scheme ?? $schemes->get('plugins.plugin');
    }

    /**
     * Get the plugin manifest
     */
    final public function manifest(): PluginManifest
    {
        if (!isset($this->manifest)) {
            $this->loadManifest();
        }
        return $this->manifest;
    }

    /**
     * Method called when the plugin is initialized
     */
    final public function initialize(): void
    {
        if ($this->initialized) {
            return;
        }

        try {
            $this->loadConfig();
            $this->loadSchemes();
            $this->loadFieldVars($this->container);
            $this->loadTranslations();
            $this->loadViews($this->container);
            $this->loadAssets();
            $this->loadServices($this->container);
        } catch (Throwable $e) {
            throw new PluginInitializationException(sprintf('Failed initialization for plugin "%s"', $this->name()), $e->getCode(), previous: $e);
        }

        $this->initialized = true;
    }

    /**
     * Return whether the plugin is enabled
     */
    final public function isEnabled(): bool
    {
        return $this->app->config()->getBool("plugins.{$this->name()}.enabled", false);
    }

    /**
     * Return whether the plugin has been initialized
     */
    final public function isInitialized(): bool
    {
        return $this->initialized;
    }

    /**
     * Get the plugin autoloader
     *
     * @internal This method is called during plugin initialization. Since it can have side effects, it should not be called directly
     */
    public function autoload(): ?ClassLoader
    {
        return null;
    }

    /**
     * Get the event listeners defined in the plugin and their corresponding methods
     *
     * @return array<string, string>
     */
    public function getEventListeners(): array
    {
        $handlers = [];

        foreach (get_class_methods($this) as $method) {
            $reflection = new ReflectionMethod($this, $method);
            if ($reflection->isPublic() && $this->isEventListenerMethod($method)) {
                $eventName = lcfirst(Str::after($method, 'on'));
                $handlers[$eventName] = $method;
            }
        }

        return $handlers;
    }

    /**
     * Get the plugin data as an array
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'          => $this->id(),
            'name'        => $this->name(),
            'path'        => $this->path(),
            'manifest'    => $this->manifest()->toArray(),
            'enabled'     => $this->isEnabled(),
            'initialized' => $this->isInitialized(),
        ];
    }

    /**
     * Load plugin manifest
     */
    protected function loadManifest(): void
    {
        $manifestPath = FileSystem::joinPaths($this->path, 'plugin.yaml');

        /** @var array<string, mixed> $data */
        $data = FileSystem::isFile($manifestPath, assertExists: false)
            ? Yaml::parseFile($manifestPath)
            : [];

        $this->manifest = new PluginManifest($data);
    }

    /**
     * Load plugin configuration into application config
     */
    protected function loadConfig(): void
    {
        foreach ($this->manifest()->config() as $key => $value) {
            if (!$this->app->config()->has("plugins.{$this->name()}.{$key}")) {
                $this->app->config()->set("plugins.{$this->name()}.{$key}", $value);
            }
        }
    }

    /**
     * Load plugin schemes
     */
    protected function loadSchemes(): void
    {
        $schemesPath = FileSystem::joinPaths($this->path(), 'schemes');
        if (FileSystem::isDirectory($schemesPath, assertExists: false)) {
            $this->app->schemes()->loadFromPath($schemesPath);
        }
    }

    /**
     * Load the variables available to the dynamic values of fields
     *
     * @since 3.0.0
     */
    protected function loadFieldVars(Container $container): void
    {
        $varsPath = FileSystem::joinPaths($this->path(), 'fields/dynamic/vars.php');
        if (FileSystem::isFile($varsPath, assertExists: false)) {
            $container->get(DynamicFieldVars::class)->add(require $varsPath);
        }
    }

    /**
     * Load plugin translations
     */
    protected function loadTranslations(): void
    {
        $translationsPath = FileSystem::joinPaths($this->path(), 'translations');
        if (FileSystem::isDirectory($translationsPath, assertExists: false)) {
            $this->app->translations()->loadFromPath($translationsPath);
        }
    }

    /**
     * Load plugin views
     */
    protected function loadViews(Container $container): void
    {
        $viewsPath = FileSystem::joinPaths($this->path(), 'views');
        if (FileSystem::isDirectory($viewsPath, assertExists: false)) {
            $container->get(ViewFactory::class)->setResolutionPaths([$this->namespace() => $viewsPath]);
        }
    }

    /**
     * Load plugin assets
     */
    protected function loadAssets(): void
    {
        $assetsPath = FileSystem::joinPaths($this->path(), 'assets');
        if (FileSystem::isDirectory($assetsPath, assertExists: false)) {
            $this->app->assets()->setResolutionPaths([
                $this->namespace() => [
                    'path' => $assetsPath,
                    'uri'  => $this->app->uri()->path("/plugins/{$this->id()}/assets"),
                ],
            ]);

            $this->app->router()->addRoute("{$this->namespace()}.assets", "/plugins/{$this->id()}/assets/{type:alpha}/{file:all}/")
                ->methods('GET')
                ->action(AssetsController::class . '@asset')
                ->actionParameters(['plugin' => $this]);
        }
    }

    /**
     * Load plugin services
     *
     * @since 2.3.2
     */
    protected function loadServices(Container $container): void {}

    /**
     * Determine if a name is a valid event listener method
     */
    private function isEventListenerMethod(string $name): bool
    {
        return str_starts_with($name, 'on') && strlen($name) > 2 && ctype_upper($name[2]);
    }
}
