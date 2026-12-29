<?php

namespace Formwork;

use ErrorException;
use Formwork\Assets\Assets;
use Formwork\Cache\CacheServiceProvider;
use Formwork\Commands\Commands;
use Formwork\Config\Config;
use Formwork\Content\ContentTypes;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Events\ExceptionThrownEvent;
use Formwork\Fields\FieldTypes;
use Formwork\Files\FilesServiceProvider;
use Formwork\Http\Events\ResponseBeforeSendEvent;
use Formwork\Http\Request;
use Formwork\Http\RequestMethod;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Languages\Languages;
use Formwork\Log\LogServiceProvider;
use Formwork\Pages\PagesServiceProvider;
use Formwork\Plugins\Plugins;
use Formwork\Router\Events\RoutesAfterLoadEvent;
use Formwork\Router\Events\RoutesBeforeLoadEvent;
use Formwork\Router\Events\RoutesLoadEvent;
use Formwork\Router\Exceptions\MethodNotAllowedException;
use Formwork\Router\Exceptions\RouteNotFoundException;
use Formwork\Router\Router;
use Formwork\Router\UriGenerator;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Templates\Templates;
use Formwork\Translations\Translations;
use Formwork\Users\UsersServiceProvider;
use LogicException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Boots the application and gives access to its core services
 */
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
        PagesServiceProvider::class,
        FilesServiceProvider::class,
        UsersServiceProvider::class,
    ];

    /**
     * Application instance
     */
    private static ?self $instance = null;

    /**
     * Installation root path
     */
    private readonly string $rootPath;

    /**
     * App services container
     */
    private Container $container;

    /**
     * Whether the app has been loaded
     */
    private bool $loaded = false;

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
     * Get the Config instance
     */
    public function config(): Config
    {
        return $this->container->get(Config::class);
    }

    /**
     * Get the Router instance
     */
    public function router(): Router
    {
        return $this->container->get(Router::class);
    }

    /**
     * Get the UriGenerator instance
     *
     * @since 2.4.0
     */
    public function uri(): UriGenerator
    {
        return $this->container->get(UriGenerator::class);
    }

    /**
     * Get the Site instance
     */
    public function site(): Site
    {
        return $this->container->get(Site::class);
    }

    /**
     * Get the Request instance
     */
    public function request(): Request
    {
        return $this->container->get(Request::class);
    }

    /**
     * Get the Schemes instance
     */
    public function schemes(): Schemes
    {
        return $this->container->get(Schemes::class);
    }

    /**
     * Get the Translations instance
     */
    public function translations(): Translations
    {
        return $this->container->get(Translations::class);
    }

    /**
     * Get the Languages instance
     *
     * @since 3.0.0
     */
    public function languages(): Languages
    {
        return $this->container->get(Languages::class);
    }

    /**
     * Get the Templates instance
     *
     * @since 3.0.0
     */
    public function templates(): Templates
    {
        return $this->container->get(Templates::class);
    }

    /**
     * Get the Assets instance
     *
     * @since 2.3.0
     */
    public function assets(): Assets
    {
        return $this->container->get(Assets::class);
    }

    /**
     * Get the EventDispatcher instance
     *
     * @since 2.3.0
     */
    public function events(): EventDispatcher
    {
        return $this->container->get(EventDispatcher::class);
    }

    /**
     * Get the Plugins instance
     *
     * @since 2.3.0
     */
    public function plugins(): Plugins
    {
        return $this->container->get(Plugins::class);
    }

    /**
     * Get the Commands instance
     *
     * @since 3.0.0
     */
    public function commands(): Commands
    {
        return $this->container->get(Commands::class);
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
     * Load the Formwork app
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
        $this->loaded = false;
    }

    /**
     * Handle a request and get the response, without sending it
     *
     * @since 2.4.0
     */
    public function handle(Request $request): Response
    {
        // Methods which are not supported cannot be handled by routes, filters and controllers
        if (RequestMethod::tryFrom((string) $request->server()->get('REQUEST_METHOD', 'GET')) === null) {
            return new Response('', ResponseStatus::NotImplemented);
        }

        $this->unload();

        $this->container->define(Request::class, $request);

        try {
            $this->load();
            $response = $this->router()->dispatch();
        } catch (Throwable $e) {
            try {
                $this->events()->dispatch(new ExceptionThrownEvent($e, $this->request()));
                $response = $this->getErrorResponse($e);
            } catch (Throwable) {
                // If an exception is thrown while handling the error, rethrow the original exception
                throw $e;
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

        try {
            $response = $this->handle(Request::fromGlobals());
        } catch (Throwable $e) {
            $response = $this->getFatalErrorResponse($e);
        }

        $response->send();

        return $response;
    }

    /**
     * Get the response for an error occurred while handling a request
     */
    private function getErrorResponse(Throwable $throwable): Response
    {
        $controller = $this->container->get(ErrorsControllerInterface::class);

        if ($throwable instanceof MethodNotAllowedException) {
            $response = $controller->error(ResponseStatus::MethodNotAllowed);
            $response->headers()->set('Allow', implode(', ', $throwable->allowedMethods()));
            return $response;
        }

        return $throwable instanceof RouteNotFoundException
            ? $controller->error(ResponseStatus::NotFound)
            : $controller->error(throwable: $throwable);
    }

    /**
     * Get the response for an error which prevents the error page from being displayed, e.g. in the configuration
     */
    private function getFatalErrorResponse(Throwable $throwable): Response
    {
        error_log("Uncaught {$throwable}");

        try {
            $message = $this->request()->isLocalhost() ? $throwable->getMessage() : null;
        } catch (Throwable) {
            $message = null;
        }

        ob_start();

        try {
            // Views are not available, so the file cannot use anything but the message
            (static fn(?string $message) => require dirname(__DIR__) . '/views/errors/fatal.php')($message);
        } finally {
            $content = (string) ob_get_clean();
        }

        return new Response($content, ResponseStatus::InternalServerError);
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

        /**
         * @var list<string>
         */
        $trustedProxies = $this->config()->getArray('system.trustedProxies', []);
        $this->request()->setTrustedProxies($trustedProxies);

        $this->plugins()->registerEnabled();

        foreach ($serviceProviders as $serviceProvider) {
            $serviceProvider->boot($this);
        }

        $this->plugins()->bootEnabled();
    }

    /**
     * Load the routes
     */
    private function loadRoutes(): void
    {
        $this->events()->dispatch(new RoutesBeforeLoadEvent($this->router()));

        $this->events()->dispatch(new RoutesLoadEvent($this->router()));

        // Plugin routes go before the system ones, which end with the route of the pages
        $this->plugins()->loadRoutes($this->router(), 'site');

        $this->router()->loadFromFile($this->config()->getString('system.routes.files.system'));

        $this->events()->dispatch(new RoutesAfterLoadEvent($this->router()));
    }

    /**
     * Load the error handler
     */
    private function loadErrorHandler(): void
    {
        ini_set('display_errors', 0);

        set_error_handler($this->handleError(...));
    }

    /**
     * Handle an error, converting it to an exception if reported
     *
     * @throws ErrorException If an error occurs that should be converted to an exception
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
