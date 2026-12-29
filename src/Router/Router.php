<?php

namespace Formwork\Router;

use Closure;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Request;
use Formwork\Http\RequestMethod;
use Formwork\Http\Response;
use Formwork\Parsers\Php;
use Formwork\Router\Events\RouteActionResolvedEvent;
use Formwork\Router\Exceptions\InvalidRouteException;
use Formwork\Router\Exceptions\MethodNotAllowedException;
use Formwork\Router\Exceptions\RouteNotFoundException;
use Formwork\Services\Container;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Registers routes, matches requests against them and generates URIs
 */
class Router
{
    /**
     * Valid request types
     *
     * @var list<string>
     */
    protected const array REQUEST_TYPES = ['HTTP', 'XHR'];

    /**
     * Valid request methods
     *
     * @var list<string>
     */
    protected const array REQUEST_METHODS = ['HEAD', 'GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Valid param separators
     */
    protected const string PARAMS_SEPARATORS = '/,;.:-_';

    /**
     * Route params regex
     */
    protected const string PARAMS_REGEX = '~([' . self::PARAMS_SEPARATORS . '])?{([A-Za-z0-9_]+)(?::([^{]+))?}(\?)?~';

    /**
     * Array containing route patterns shortcuts
     *
     * @var array<string, string>
     */
    protected const array PATTERN_SHORTCUTS = [
        'all'     => '[^?#]+',
        'any'     => '[^/?#]+',
        'slug'    => '[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*',
        'alnum'   => '[A-Za-z0-9]+',
        'alpha'   => '[A-Za-z]+',
        'digits'  => '[0-9]+',
        'xdigits' => '[0-9a-f]+',
        'number'  => '[1-9][0-9]*',
        'base64'  => '[A-Za-z0-9+/]+={0,2}',
    ];

    /**
     * Route collection
     */
    protected readonly RouteCollection $routes;

    /**
     * Route filters collection
     */
    protected readonly RouteFilterCollection $filters;

    /**
     * Path of the request to match routes against, with leading and trailing slashes
     */
    protected string $requestPath;

    /**
     * Currently matched route
     */
    protected ?Route $current = null;

    /**
     * Route params
     */
    protected RouteParams $params;

    public function __construct(
        protected readonly Container $container,
        protected readonly Request $request,
        protected readonly EventDispatcher $events,
    ) {
        $this->routes = new RouteCollection();
        $this->filters = new RouteFilterCollection();
        $this->params = new RouteParams([]);
        $this->setRequestPath($this->request->uri());
    }

    /**
     * Get the path of the request to match routes against
     */
    public function requestPath(): string
    {
        return $this->requestPath;
    }

    /**
     * Check if the request has the given prefix
     */
    public function requestHasPrefix(string $prefix): bool
    {
        return $this->matchPrefix($prefix);
    }

    /**
     * Set the path of the request to match routes against from a URI
     *
     * @throws UnexpectedValueException If the request path cannot be determined
     */
    public function setRequestPath(string $uri): void
    {
        $path = Uri::path($uri) ?? throw new UnexpectedValueException('Cannot get request path');
        $this->requestPath = Str::wrap(Path::normalize($path), '/');
    }

    /**
     * Add a new route
     */
    public function addRoute(string $name, string $path): Route
    {

        $this->routes->add($route = new Route($name, $path));
        return $route;
    }

    /**
     * Get the route collection
     */
    public function routes(): RouteCollection
    {
        return $this->routes;
    }

    /**
     * Add a new filter
     *
     * @param callable|string $action
     */
    public function addFilter(string $name, $action): RouteFilter
    {
        $this->filters->add($routeFilter = new RouteFilter($name, $action));
        return $routeFilter;
    }

    /**
     * Get the route filter collection
     */
    public function filters(): RouteFilterCollection
    {
        return $this->filters;
    }

    /**
     * Get the current route
     */
    public function current(): ?Route
    {
        return $this->current;
    }

    /**
     * Get the current route params
     */
    public function params(): RouteParams
    {
        return $this->params;
    }

    /**
     * Dispatch the matching route
     *
     * @throws MethodNotAllowedException If a route matches the request only with other methods
     * @throws RouteNotFoundException    If no route matches the request
     */
    public function dispatch(): Response
    {
        foreach ($this->filters as $filter) {
            if (!$this->matchFilter($filter)) {
                continue;
            }

            $filterCallback = $this->parseAction($filter->getAction());

            if (($result = $this->container->call($filterCallback)) !== null) {
                return $result;
            }
        }

        /**
         * @var Route $route
         */
        foreach ($this->routes as $route) {
            if (!$this->matchRoute($route)) {
                continue;
            }

            $compiledRoute = $this->compileRoute($route);

            if (preg_match($compiledRoute->regex(), $this->requestPath, $matches, PREG_UNMATCHED_AS_NULL)) {
                // Remove entire matches from $matches array
                array_shift($matches);

                $params = $this->buildParams($compiledRoute->params(), $matches);

                // Check route constraints
                foreach ($route->getConstraints() as $param => $constraint) {
                    $value = $params->get($param);
                    if ($constraint instanceof Closure) {
                        if (!$this->container->call($constraint, ['value' => $value])) {
                            continue 2;
                        }
                    } elseif (!in_array($value, $constraint, true)) {
                        continue 2;
                    }
                }

                $this->current = $route;

                $this->params = $params;

                $this->container->define(RouteParams::class, $this->params);

                $routeCallback = $this->events->dispatch(new RouteActionResolvedEvent(
                    $route,
                    $this->parseAction($route->getAction(), $route->getActionParameters()),
                ))->action();

                return $this->container->call($routeCallback);
            }
        }

        $allowedMethods = $this->allowedMethods();

        throw $allowedMethods !== []
            ? new MethodNotAllowedException(sprintf('No route matches with "%s" and method "%s"', $this->requestPath, $this->request->method()->value), $allowedMethods)
            : new RouteNotFoundException(sprintf('No route matches with "%s"', $this->requestPath));
    }

    /**
     * Generate a route with the given params
     *
     * @param array<string, mixed> $params
     */
    public function generate(string $name, array $params): string
    {
        if (($route = $this->routes->get($name)) === null) {
            throw new InvalidArgumentException(sprintf('Route "%s" does not exist', $name));
        }
        return $this->generateRoute($route, $params);
    }

    /**
     * Generate a route with the given params overriding the current ones
     *
     * @param array<string, mixed> $params
     */
    public function generateWith(string $name, array $params): string
    {
        if (($route = $this->routes->get($name)) === null) {
            throw new InvalidArgumentException(sprintf('Route "%s" does not exist', $name));
        }
        return $this->generateRoute($route, $params + $this->params->toArray());
    }

    /**
     * Rewrite the current route with the given params
     *
     * @param array<string, mixed> $params
     *
     * @throws RuntimeException If the router has not dispatched the request yet
     */
    public function rewrite(array $params): string
    {
        if ($this->current === null) {
            throw new RuntimeException('Cannot rewrite current route: router has not dispatched the request yet');
        }
        return $this->generateRoute($this->current, $params + $this->params->toArray());
    }

    /**
     * Load the routes and filters from a file
     *
     * @param array<string, mixed> $actionParameters
     */
    public function loadFromFile(string $path, ?string $prefix = null, array $actionParameters = []): void
    {
        /**
         * @var array{
         *     routes?: array<string, array{
         *         path: string,
         *         action: callable|string,
         *         actionParameters?: array<string, mixed>,
         *         where?: array<string, array<mixed>|Closure>,
         *         prefix?: string
         *     }>,
         *     filters?: array<string, array{
         *         action: callable|string,
         *         prefix?: string,
         *         methods?: list<string>,
         *         types?: list<string>,
         *     }>,
         * }
         */
        $data = Php::parseFile($path);

        /**
         * @param Route|RouteFilter                                   $o
         * @param array{methods?: list<string>, types?: list<string>} $props
         */
        $setProps = static function ($o, array $props, ?string $prefix): void {
            if (isset($props['methods'])) {
                $o->methods(...$props['methods']);
            }

            if (isset($props['types'])) {
                $o->types(...$props['types']);
            }

            if ($prefix !== null) {
                $o->prefix($prefix);
            }
        };

        if (isset($data['routes'])) {
            foreach ($data['routes'] as $routeName => $route) {
                $r = $this->addRoute($routeName, $route['path'])
                    ->action($route['action'])
                    ->actionParameters(($route['actionParameters'] ?? []) + $actionParameters);

                if (isset($route['where'])) {
                    foreach ($route['where'] as $param => $constraint) {
                        $r->where($param, $constraint);
                    }
                }

                $setProps($r, $route, $route['prefix'] ?? $prefix);
            }
        }

        if (isset($data['filters'])) {
            foreach ($data['filters'] as $filterName => $filter) {
                $f = $this->addFilter($filterName, $filter['action']);
                $setProps($f, $filter, $filter['prefix'] ?? $prefix);
            }
        }
    }

    /**
     * Compile a route to a valid regex and a list of params
     *
     * @throws InvalidRouteException If the route compilation fails
     */
    protected function compileRoute(Route $route): CompiledRoute
    {
        $path = Str::wrap(Path::join([$route->getPrefix(), $route->getPath()]), '/');

        /**
         * @var list<string> $params
         */
        $params = [];

        $literals = preg_split(self::PARAMS_REGEX, $path);

        if ($literals === false || preg_match_all(self::PARAMS_REGEX, $path, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL) === false) {
            throw new InvalidRouteException(sprintf('Compilation of route "%s" failed with error: %s', $route->getName(), preg_last_error_msg()));
        }

        // There is always one more literal segment than parameters
        $regex = preg_quote($literals[0], '~');

        foreach ($matches as $i => [, $separator, $param, $pattern, $optional]) {
            $param = $this->validateParamName($param, $params);
            $separator = $this->validateSeparator($separator, $param);

            $params[] = $param;

            $pattern = $this->resolvePatternShortcut($pattern);

            $regex .= sprintf($optional !== null ? '(?:%s(%s))?' : '%s(%s)', preg_quote($separator, '~'), $pattern);
            $regex .= preg_quote($literals[$i + 1], '~');
        }

        // Wrap the regex in tilde delimiters and ensure the regex matches the entire string.
        // A non-capturing group is added to avoid issues with alternation
        $regex = '~^(?:' . $regex . ')$~';

        return new CompiledRoute($path, $regex, $params);
    }

    /**
     * Generate the path of a route with the given params
     *
     * @param array<string, mixed> $params
     *
     * @throws InvalidArgumentException If non-optional parameters are missing or have invalid values
     * @throws InvalidRouteException    If the route generation fails
     */
    protected function generateRoute(Route $route, array $params): string
    {
        $path = Str::wrap(Path::join([$route->getPrefix(), $route->getPath()]), '/');

        $result = preg_replace_callback(self::PARAMS_REGEX, function (array $matches) use ($params): string {
            [, $separator, $param, $pattern, $optional] = $matches;

            $param = $this->validateParamName($param, []);
            $separator = $this->validateSeparator($separator, $param);

            if (!isset($params[$param])) {
                if ($optional === null) {
                    throw new InvalidArgumentException(sprintf('Non-optional parameter "%s" requires a value to generate route', $param));
                }
                return '';
            }

            $pattern = $this->resolvePatternShortcut($pattern);

            // Wrap the regex in tilde delimiters, so we don't need to escape slashes, ensure the regex matches the entire string.
            // A non-capturing group is added to avoid issues with alternation. Values are matched against the URL-decoded
            // form, as is done for the request path, so that already encoded values (e.g. `%3D`) are accepted
            if (!(bool) preg_match('~^(?:' . trim($pattern, '^$') . ')$~', rawurldecode((string) $params[$param]))) {
                throw new InvalidArgumentException(sprintf('Invalid value for param "%s"', $param));
            }

            return $separator . $params[$param];
        }, $path, -1, $count, PREG_UNMATCHED_AS_NULL);

        if ($result === null) {
            throw new InvalidRouteException(sprintf('Generation of route "%s" failed with error: %s', $route->getName(), preg_last_error_msg()));
        }

        return Path::normalize($result);
    }

    /**
     * Build the route params
     *
     * @param list<string>            $names
     * @param array<int, string|null> $matches
     */
    protected function buildParams(array $names, array $matches): RouteParams
    {
        $params = [];

        // Build an associative array using params as keys and matches as values
        foreach ($matches as $i => $match) {
            if ($match !== null) {
                $param = $names[$i];
                // The request path keeps encoded the characters that would change its structure, like `/` or `?`
                $params[$param] = rawurldecode($match);
            }
        }

        return new RouteParams($params);
    }

    /**
     * Resolve a pattern shortcut
     */
    protected function resolvePatternShortcut(?string $pattern): string
    {
        $pattern ??= 'any';
        return self::PATTERN_SHORTCUTS[$pattern] ?? $pattern;
    }

    /**
     * Parse a route action
     *
     * @param callable|string      $action
     * @param array<string, mixed> $actionParameters
     *
     * @throws InvalidRouteException If the callback is invalid
     */
    protected function parseAction($action, array $actionParameters = []): Closure
    {
        // Parse Class@method callback syntax
        if (is_string($action) && str_contains($action, '@')) {
            /**
             * @var class-string $controller
             */
            [$controller, $method] = explode('@', $action, 2);
            $class = $this->container->build($controller, $actionParameters);
            return $class->{$method}(...);
        }

        if (is_callable($action)) {
            return Closure::fromCallable($action);
        }

        throw new InvalidRouteException('Invalid callback');
    }

    /**
     * Validate a param separator
     *
     * @throws InvalidRouteException If the parameter is not preceded by a separator
     */
    protected function validateSeparator(?string $separator, string $param): string
    {
        if ($separator === null) {
            throw new InvalidRouteException(sprintf('Parameter "%s" must be preceded by a separator', $param));
        }

        return $separator;
    }

    /**
     * Validate a param name
     *
     * @param list<string> $params
     *
     * @throws InvalidRouteException If the parameter name is empty or has been used more than once
     */
    protected function validateParamName(?string $param, array $params): string
    {
        if ($param === null) {
            throw new InvalidRouteException('Unexpected empty parameter name');
        }

        if (in_array($param, $params, true)) {
            throw new InvalidRouteException(sprintf('Parameter "%s" cannot be used more than once', $param));
        }

        return $param;
    }

    /**
     * Check if the method of the current request is among the given ones
     *
     * @param list<string> $methods
     */
    protected function matchMethods(array $methods): bool
    {
        $method = $this->request->method();

        // HEAD method is equivalent to GET method
        if ($method === RequestMethod::HEAD) {
            $method = RequestMethod::GET;
        }

        return in_array($method->value, $methods, true);
    }

    /**
     * Get the methods accepted by the routes which would match the current request with another method, if there are any
     *
     * @return list<string>
     */
    protected function allowedMethods(): array
    {
        $methods = [];

        /**
         * @var Route $route
         */
        foreach ($this->routes as $route) {
            if (
                $this->matchTypes($route->getTypes())
                && $this->matchPrefix($route->getPrefix())
                && preg_match($this->compileRoute($route)->regex(), $this->requestPath)
            ) {
                $methods = [...$methods, ...$route->getMethods()];
            }
        }

        // HEAD method is equivalent to GET method
        if (in_array(RequestMethod::GET->value, $methods, true)) {
            $methods[] = RequestMethod::HEAD->value;
        }

        // If the current method is accepted, the request does not match because of the constraints of the routes
        return in_array($this->request->method()->value, $methods, true) ? [] : array_values(array_unique($methods));
    }

    /**
     * Check if the type of the current request (HTTP, XHR) is among the given ones
     *
     * @param list<string> $types
     */
    protected function matchTypes(array $types): bool
    {
        return in_array($this->request->type()->value, $types, true);
    }

    /**
     * Check if the current request has the given prefix
     */
    protected function matchPrefix(?string $prefix): bool
    {
        return $prefix === null || str_starts_with($this->requestPath, Str::wrap($prefix, '/'));
    }

    /**
     * Check if the current request matches the requirements of a filter
     */
    protected function matchFilter(RouteFilter $routeFilter): bool
    {
        return $this->matchMethods($routeFilter->getMethods())
            && $this->matchTypes($routeFilter->getTypes())
            && $this->matchPrefix($routeFilter->getPrefix())
            && !array_any($routeFilter->getExceptions(), $this->matchPrefix(...));
    }

    /**
     * Check if the current request matches the requirements of a route
     */
    protected function matchRoute(Route $route): bool
    {
        return $this->matchMethods($route->getMethods())
            && $this->matchTypes($route->getTypes())
            && $this->matchPrefix($route->getPrefix());
    }
}
