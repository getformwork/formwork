<?php

namespace Formwork\Cms;

use BadMethodCallException;
use ErrorException;
use Formwork\Assets\Assets;
use Formwork\Cms\Events\ExceptionThrownEvent;
use Formwork\Cms\Events\ResponseBeforeSendEvent;
use Formwork\Cms\Events\RoutesAfterLoadEvent;
use Formwork\Cms\Events\RoutesBeforeLoadEvent;
use Formwork\Config\Config;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Panel\Panel;
use Formwork\Plugins\Plugins;
use Formwork\Router\Router;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Traits\SingletonClass;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class App
{
    use SingletonClass;

    /**
     * Current Formwork version
     */
    public const string VERSION = '2.4.3';

    /**
     * Installation root path
     */
    private string $rootPath;

    /**
     * App services container
     */
    private Container $container;

    /**
     * Whether the app has been loaded
     */
    private bool $loaded = false;

    /**
     * @param ?string $rootPath Installation root path, defaults to the `ROOT_PATH` constant if defined
     */
    public function __construct(?string $rootPath = null)
    {
        $this->initializeSingleton();

        if ($rootPath === null && !defined('ROOT_PATH')) {
            throw new RuntimeException('ROOT_PATH constant is not defined and no root path was provided');
        }

        $this->rootPath = rtrim($rootPath ?? ROOT_PATH, '/\\');

        $this->container = new Container();
    }

    /**
     * @param list<mixed> $arguments
     *
     * @throws BadMethodCallException If the called method is not defined
     */
    public function __call(string $name, array $arguments): mixed
    {
        if ($this->container->has($name)) {
            return $this->container->get($name);
        }
        throw new BadMethodCallException(sprintf('Call to undefined method %s::%s()', self::class, $name));
    }

    /**
     * Get the installation root path
     *
     * @since 2.4.0
     */
    public function rootPath(): string
    {
        return $this->rootPath;
    }

    /**
     * Get the Formwork system path
     *
     * @since 2.4.0
     */
    public function systemPath(): string
    {
        return defined('SYSTEM_PATH') ? SYSTEM_PATH : dirname(__DIR__, 2);
    }

    /**
     * Get Config instance
     */
    public function config(): Config
    {
        return $this->container->get(Config::class);
    }

    /**
     * Get Router instance
     */
    public function router(): Router
    {
        return $this->container->get(Router::class);
    }

    /**
     * Get UriGenerator instance
     *
     * @since 2.4.0
     */
    public function uri(): UriGenerator
    {
        return $this->container->get(UriGenerator::class);
    }

    /**
     * Get Site instance
     */
    public function site(): Site
    {
        return $this->container->get(Site::class);
    }

    /**
     * Get Request instance
     */
    public function request(): Request
    {
        return $this->container->get(Request::class);
    }

    /**
     * Get Schemes instance
     */
    public function schemes(): Schemes
    {
        return $this->container->get(Schemes::class);
    }

    /**
     * Get Translations instance
     */
    public function translations(): Translations
    {
        return $this->container->get(Translations::class);
    }

    /**
     * Get Assets instance
     *
     * @since 2.3.0
     */
    public function assets(): Assets
    {
        return $this->container->get(Assets::class);
    }

    /**
     * Get Panel instance
     */
    public function panel(): Panel
    {
        return $this->container->get(Panel::class);
    }

    /**
     * Get EventDispatcher instance
     *
     * @since 2.3.0
     */
    public function events(): EventDispatcher
    {
        return $this->container->get(EventDispatcher::class);
    }

    /**
     * Get Plugins instance
     *
     * @since 2.3.0
     */
    public function plugins(): Plugins
    {
        return $this->container->get(Plugins::class);
    }

    /**
     * Check if a service is defined in the container
     *
     * @since 2.3.6
     *
     * @param class-string<T>|string $name
     */
    public function hasService(string $name): bool
    {
        return $this->container->has($name);
    }

    /**
     * Get a service from the container
     *
     * @template T of object
     *
     * @param class-string<T>|string $name
     *
     * @return ($name is class-string<T> ? T : object)
     */
    public function getService(string $name): object
    {
        return $this->container->get($name);
    }

    /**
     * Load Formwork app
     *
     * @since 2.1.0
     *
     * @internal
     */
    public function load(): void
    {
        if ($this->loaded) {
            return;
        }

        $this->loadServices($this->container);
        $this->plugins()->initializeEnabled();
        $this->loadRoutes();
        $this->loaded = true;
    }

    /**
     * Unload Formwork, so that the next load starts from a clean state
     *
     * @since 2.4.0
     *
     * @internal
     */
    public function unload(): void
    {
        $this->container = new Container();
        $this->loaded = false;
    }

    /**
     * Handle a request and get the response, without sending it
     *
     * The request is handled by a fresh load of the app.
     *
     * @since 2.4.0
     */
    public function handle(Request $request): Response
    {
        $this->unload();

        $this->container->define(Request::class, $request)
            ->alias('request');

        try {
            $this->load();
            $response = $this->router()->dispatch();
        } catch (Throwable $throwable) {
            try {
                $this->events()->dispatch(new ExceptionThrownEvent($throwable, $this->request()));
                $controller = $this->container->get(ErrorsControllerInterface::class);
                $response = $controller->error(throwable: $throwable);
            } catch (Throwable) {
                // If an exception is thrown while handling the error, rethrow the original exception
                throw $throwable;
            }
        }

        $this->request()->session()->save();

        $response->prepare($this->request());

        $this->events()->dispatch(new ResponseBeforeSendEvent($response, $this->request()));

        return $response;
    }

    /**
     * Run Formwork
     */
    public function run(): Response
    {
        $this->loadErrorHandler();

        $response = $this->handle(Request::fromGlobals());

        $response->send();

        return $response;
    }

    /**
     * Define app services
     */
    private function loadServices(Container $container): void
    {
        $container->define(Container::class, $container)
            ->lazy(false);

        $container->define(self::class, $this)
            ->lazy(false);

        $definitions = require $this->systemPath() . '/config/services/services.php';
        $definitions($container);

        $container->resolveEagerServices();
    }

    /**
     * Load routes
     */
    private function loadRoutes(): void
    {
        $this->events()->dispatch(new RoutesBeforeLoadEvent($this->router()));

        if ($this->config()->getBool('system.panel.enabled')) {
            $panelPrefix = Str::wrap($this->config()->getString('system.panel.root'), '/');

            // Plugin routes go before the panel ones, which end with a catch-all route
            foreach ($this->plugins() as $plugin) {
                if ($plugin->isInitialized() && FileSystem::exists($routesFile = FileSystem::joinPaths($plugin->path(), 'routes', 'panel.php'))) {
                    $this->router()->loadFromFile($routesFile, $panelPrefix);
                }
            }

            $this->router()->loadFromFile($this->config()->getString('system.routes.files.panel'), $panelPrefix);
        }

        $this->router()->loadFromFile($this->config()->getString('system.routes.files.system'));

        $this->events()->dispatch(new RoutesAfterLoadEvent($this->router()));
    }

    /**
     * Load error handler
     */
    private function loadErrorHandler(): void
    {
        ini_set('display_errors', 0);

        set_error_handler($this->handleError(...));
    }

    /**
     * Handle an error, converting it to an exception if reported
     *
     * @throws ErrorException When an error occurs that should be converted to an exception
     */
    private function handleError(int $severity, string $message, string $file, int $line): false
    {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        if ($severity === E_USER_DEPRECATED) {
            $this->logDeprecation($message, $file, $line);
            // Let PHP report the deprecation as well
            return false;
        }

        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    /**
     * Log a deprecation on the deprecations channel, if available
     */
    private function logDeprecation(string $message, string $file, int $line): void
    {
        if (!$this->container->has('logger.deprecations')) {
            return;
        }

        // Errors triggered while logging are not passed again to the error handler by PHP
        try {
            /** @var LoggerInterface $logger */
            $logger = $this->container->get('logger.deprecations');
            $logger->notice($message, ['file' => $file, 'line' => $line]);
        } catch (Throwable) {
            // Deprecations triggered while the logger cannot be resolved or written are only reported by PHP
        }
    }
}
