<?php

namespace Formwork\Pages;

use Closure;
use Formwork\Content\Criteria;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Utils\Path;
use Formwork\Utils\Str;

/**
 * Routes defined by the pages with `routes.canonical` and `routes.aliases`, in addition to their own
 *
 * @internal
 *
 * @since 3.0.0
 */
final readonly class PageRoutes
{
    public function __construct(
        private Pages $pages,
    ) {}

    /**
     * Get a route with leading and trailing slashes, or `null` if it is empty or not valid
     */
    public static function normalize(mixed $route): ?string
    {
        return is_string($route) && $route !== '' ? Path::normalize(Str::wrap(rawurldecode($route), '/')) : null;
    }

    /**
     * Get the id of the page which defines a route, or `null` if there is none
     */
    public function find(string $route): ?string
    {
        return $this->all()[self::normalize($route) ?? ''] ?? null;
    }

    /**
     * Get the ids of the pages by the routes they define. If more pages have the same one, canonical routes come first
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $isDefined = static fn(string $field): Closure => static fn(Criteria $criteria): Criteria => $criteria
            ->where($field, '!=', null)
            ->where($field, '!=', '')
            ->where($field, '!=', []);

        $canonicalRoutes = [];
        $aliases = [];

        // All of them are requested at once, so that wrong routes do not fill the cache
        foreach ($this->pages->where($isDefined('routes.canonical'))->orWhere($isDefined('routes.aliases'))->select('route', 'routes.canonical', 'routes.aliases') as $routes) {
            $canonicalRoutes[self::normalize($routes['routes.canonical']) ?? ''] ??= $routes['route'];

            foreach ((array) $routes['routes.aliases'] as $alias) {
                $aliases[self::normalize($alias) ?? ''] ??= $routes['route'];
            }
        }

        $definedRoutes = [...$aliases, ...$canonicalRoutes];
        unset($definedRoutes['']);

        return $definedRoutes;
    }

    /**
     * Ensure that no other page responds to the routes defined by a page
     *
     * @param array<mixed> $routes
     * @param string|null  $path   Current path of the page, or `null` if it is new
     *
     * @throws InvalidValueException If a route is already used
     */
    public function check(array $routes, ?string $path): void
    {
        foreach ([$routes['canonical'] ?? null, ...(array) ($routes['aliases'] ?? [])] as $route) {
            $page = self::normalize($route) !== null ? $this->pages->resolve($route) : null;

            if ($page !== null && $page->relativePath() !== $path) {
                throw new InvalidValueException(sprintf('The route "%s" is already used by the page "%s"', $route, $page->route()), 'routeAlreadyUsed');
            }
        }
    }
}
