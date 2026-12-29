<?php

namespace Formwork\Plugins;

use Composer\Autoload\ClassLoader;
use Formwork\App;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Parsers\Yaml;
use Formwork\Schemes\Scheme;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use InvalidArgumentException;
use ReflectionMethod;
use UnexpectedValueException;

/**
 * Provides the base for plugins, handling their manifest, scheme, services and event listeners
 *
 * @since 2.3.0
 */
abstract class Plugin implements Arrayable, ServiceProviderInterface
{
    /**
     * Plugin ID
     */
    protected readonly string $id;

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
        protected readonly string $path,
        protected readonly App $app,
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

                // The labels of the scheme are in the translations of the plugin, not loaded until it is enabled
                if (FileSystem::isDirectory($translationsPath = FileSystem::joinPaths($this->path(), 'translations'), assertExists: false)) {
                    $this->app->translations()->loadFromPath($translationsPath);
                }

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
     *
     * @throws UnexpectedValueException If a property of the manifest or its value is not valid
     */
    final public function manifest(): PluginManifest
    {
        if (!isset($this->manifest)) {
            $this->loadManifest();
        }
        return $this->manifest;
    }

    /**
     * Get the default config of the plugin, defined in its manifest, with the references resolved
     *
     * @return array<string, mixed>
     *
     * @since 3.0.0
     */
    final public function defaultConfig(): array
    {
        return $this->app->config()->resolveValues(Arr::undot($this->manifest()->config()), [
            '%ROOT_PATH%'   => $this->app->rootPath(),
            '%SYSTEM_PATH%' => $this->app->systemPath(),
        ]);
    }

    /**
     * Define the services of the plugin
     *
     * @since 3.0.0
     */
    public function register(Container $container): void {}

    /**
     * Method called when the services of the core and of all the enabled plugins are defined
     *
     * @since 3.0.0
     */
    public function boot(App $app): void {}

    /**
     * Check if the plugin is enabled
     */
    final public function isEnabled(): bool
    {
        return $this->app->config()->getBool("plugins.{$this->name()}.enabled", false);
    }

    /**
     * Check if the plugin has been initialized
     */
    final public function isInitialized(): bool
    {
        return $this->initialized;
    }

    /**
     * Boot the plugin, unless it has already been initialized
     */
    final public function initialize(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->boot($this->app);

        $this->initialized = true;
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
        $eventListeners = [];

        foreach (get_class_methods($this) as $method) {
            $reflection = new ReflectionMethod($this, $method);
            if ($reflection->isPublic() && $this->isEventListenerMethod($method)) {
                $eventName = lcfirst(Str::after($method, 'on'));
                $eventListeners[$eventName] = $method;
            }
        }

        return $eventListeners;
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
     * Load the plugin manifest
     *
     * @throws UnexpectedValueException If a property of the manifest or its value is not valid
     */
    protected function loadManifest(): void
    {
        $manifestPath = FileSystem::joinPaths($this->path, 'plugin.yaml');

        /** @var array<string, mixed> $data */
        $data = FileSystem::isFile($manifestPath, assertExists: false)
            ? Yaml::parseFile($manifestPath)
            : [];

        try {
            $this->manifest = new PluginManifest($data);
        } catch (UnexpectedValueException $e) {
            throw new UnexpectedValueException(sprintf('Invalid manifest of plugin "%s": %s', $this->id, $e->getMessage()), $e->getCode(), previous: $e);
        }
    }

    /**
     * Check if a name is the one of an event listener method
     */
    private function isEventListenerMethod(string $name): bool
    {
        return str_starts_with($name, 'on') && strlen($name) > 2 && ctype_upper($name[2]);
    }
}
