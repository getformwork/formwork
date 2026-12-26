<?php

namespace Formwork;

use ErrorException;
use Formwork\Assets\Assets;
use Formwork\Backup\BackupServiceProvider;
use Formwork\Cache\CacheServiceProvider;
use Formwork\Collections\AbstractCollection;
use Formwork\Commands\Commands;
use Formwork\Config\Config;
use Formwork\Content\ContentServiceProvider;
use Formwork\Content\ContentType;
use Formwork\Content\ContentTypes;
use Formwork\Content\Item;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Events\ExceptionThrownEvent;
use Formwork\Fields\FieldTypes;
use Formwork\Files\FilesServiceProvider;
use Formwork\Http\Events\ResponseBeforeSendEvent;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Languages\Languages;
use Formwork\Log\LogServiceProvider;
use Formwork\Pages\Page;
use Formwork\Pages\Pages;
use Formwork\Panel\Panel;
use Formwork\Panel\PanelServiceProvider;
use Formwork\Plugins\Plugins;
use Formwork\Router\Events\RoutesAfterLoadEvent;
use Formwork\Router\Events\RoutesBeforeLoadEvent;
use Formwork\Router\Events\RoutesLoadEvent;
use Formwork\Router\Router;
use Formwork\Router\UriGenerator;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Statistics\StatisticsServiceProvider;
use Formwork\Templates\Templates;
use Formwork\Translations\Translations;
use Formwork\Updater\UpdaterServiceProvider;
use Formwork\Users\Users;
use Formwork\Users\UsersServiceProvider;
use InvalidArgumentException;
use LogicException;
use Psr\Log\LoggerInterface;
use Throwable;

final class App
{
    /**
     * Current Formwork version
     */
    public const string VERSION = '3.0.0-dev';

    /**
     * Service providers of the core
     *
     * @var list<class-string<ServiceProviderInterface>>
     */
    private const array SERVICE_PROVIDERS = [
        CoreServiceProvider::class,
        LogServiceProvider::class,
        CacheServiceProvider::class,
        ContentServiceProvider::class,
        FilesServiceProvider::class,
        UsersServiceProvider::class,
        PanelServiceProvider::class,
        StatisticsServiceProvider::class,
        BackupServiceProvider::class,
        UpdaterServiceProvider::class,
    ];

    /**
     * Application instance
     */
    private static ?self $instance = null;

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
     * Page or item being displayed
     */
    private Page|Item|null $current = null;

    /**
     * @param string $rootPath Installation root path
     *
     * @throws LogicException If the application has already been created
     */
    public function __construct(string $rootPath)
    {
        if (self::$instance !== null) {
            throw new LogicException('The application has already been created');
        }

        self::$instance = $this;

        $this->rootPath = rtrim($rootPath, '/\\');

        $this->container = new Container();
    }

    /**
     * Get the application instance
     *
     * @throws LogicException If the application has not been created yet
     */
    public static function instance(): self
    {
        return self::$instance ?? throw new LogicException('The application has not been created yet');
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
        return dirname(__DIR__);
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
     * Get Languages instance
     *
     * @since 3.0.0
     */
    public function languages(): Languages
    {
        return $this->container->get(Languages::class);
    }

    /**
     * Get Templates instance
     *
     * @since 3.0.0
     */
    public function templates(): Templates
    {
        return $this->container->get(Templates::class);
    }

    /**
     * Get Pages instance
     *
     * @since 3.0.0
     */
    public function pages(): Pages
    {
        return $this->container->get(Pages::class);
    }

    /**
     * Get Users instance
     *
     * @since 3.0.0
     */
    public function users(): Users
    {
        return $this->container->get(Users::class);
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
     * Get Commands instance
     *
     * @since 3.0.0
     */
    public function commands(): Commands
    {
        return $this->container->get(Commands::class);
    }

    /**
     * Get a type of content by name, e.g. `pages`
     *
     * @throws InvalidArgumentException If the content type is not defined
     *
     * @return ($name is 'pages' ? Pages : ContentType<object, AbstractCollection<mixed>>)
     *
     * @since 3.0.0
     */
    public function content(string $name): ContentType
    {
        return $this->contentTypes()->get($name);
    }

    /**
     * Get the types of content available
     *
     * @since 3.0.0
     */
    public function contentTypes(): ContentTypes
    {
        return $this->container->get(ContentTypes::class);
    }

    /**
     * Get the page, or the item of another content type, being displayed, if any
     *
     * @since 3.0.0
     */
    public function current(): Page|Item|null
    {
        return $this->current;
    }

    /**
     * Set the page or the item being displayed, e.g. to show the error page instead of the requested one
     *
     * @template T of Page|Item
     *
     * @param T $current
     *
     * @return T
     *
     * @since 3.0.0
     */
    public function setCurrent(Page|Item $current): Page|Item
    {
        return $this->current = $current;
    }

    /**
     * Get the types of fields available in schemes
     *
     * @since 3.0.0
     */
    public function fieldTypes(): FieldTypes
    {
        return $this->container->get(FieldTypes::class);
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

        $this->loadServices();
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
        $this->current = null;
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

        $this->container->define(Request::class, $request);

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
     * Load the services of the core and of the enabled plugins
     */
    private function loadServices(): void
    {
        $this->container->define(Container::class, $this->container);

        $this->container->define(self::class, $this);

        $serviceProviders = array_map(static fn(string $class): ServiceProviderInterface => new $class(), self::SERVICE_PROVIDERS);

        foreach ($serviceProviders as $serviceProvider) {
            $serviceProvider->register($this->container);
        }

        $this->plugins()->registerEnabled();

        foreach ($serviceProviders as $serviceProvider) {
            $serviceProvider->boot($this);
        }

        $this->plugins()->bootEnabled();
    }

    /**
     * Load routes
     */
    private function loadRoutes(): void
    {
        $this->events()->dispatch(new RoutesBeforeLoadEvent($this->router()));

        $this->events()->dispatch(new RoutesLoadEvent($this->router()));

        // Plugin routes go before the system ones, which end with the route of the pages
        $this->plugins()->loadRoutes($this->router(), 'site');

        $this->contentTypes()->loadRoutes($this->router());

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
