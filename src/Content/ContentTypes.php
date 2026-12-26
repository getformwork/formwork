<?php

namespace Formwork\Content;

use Closure;
use Formwork\Collections\AbstractCollection;
use Formwork\Controllers\ItemsController;
use Formwork\Router\Router;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Utils\Str;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Holds the types of content available, by name
 *
 * A type is defined by the scheme `content.<name>`, or added with the function creating it if it has its own class
 *
 * @since 3.0.0
 */
final class ContentTypes
{
    /**
     * Functions creating the content types
     *
     * @var array<string, Closure>
     */
    private array $factories = [];

    /**
     * Content types already created
     *
     * @var array<string, ContentType<object, AbstractCollection<mixed>>>
     */
    private array $contentTypes = [];

    public function __construct(
        private Container $container,
        private Schemes $schemes,
    ) {}

    /**
     * Add a content type, replacing the one with the same name if already defined
     *
     * @param Closure $factory Function returning the content type, whose parameters are resolved from the services
     */
    public function add(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->contentTypes[$name]);
    }

    /**
     * Return whether a content type is defined
     */
    public function has(string $name): bool
    {
        return isset($this->factories[$name]) || $this->schemes->has("content.{$name}");
    }

    /**
     * Get the names of the content types
     *
     * @return list<string>
     */
    public function names(): array
    {
        $names = array_keys($this->factories);

        foreach ($this->schemes->ids() as $id) {
            if (str_starts_with($id, 'content.')) {
                $names[] = Str::after($id, 'content.');
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Add the routes of the content types whose items have their own pages
     *
     * If an item does not exist the route does not match, so that the request can reach the pages and their files
     *
     * @internal
     */
    public function loadRoutes(Router $router): void
    {
        foreach ($this->names() as $name) {
            // The other content types are not created if they are not needed
            if (!$this->schemes->has("content.{$name}") || $this->schemes->get("content.{$name}")->options()->get('route') === null) {
                continue;
            }

            $items = $this->get($name);

            if ($items instanceof Items && ($route = $items->route()) !== null) {
                $router->addRoute("content.{$name}", $route)
                    ->action(ItemsController::class . '@load')
                    ->actionParameters(['items' => $items])
                    ->methods('GET', 'POST')
                    ->where('id', static fn(string $value): bool => $items->has($value));
            }
        }
    }

    /**
     * Get a content type by name
     *
     * @throws InvalidArgumentException If the content type is not defined
     *
     * @return ContentType<object, AbstractCollection<mixed>>
     */
    public function get(string $name): ContentType
    {
        if (isset($this->contentTypes[$name])) {
            return $this->contentTypes[$name];
        }

        if (!$this->has($name)) {
            throw new InvalidArgumentException(sprintf('Content type "%s" does not exist', $name));
        }

        $contentType = isset($this->factories[$name])
            ? $this->container->call($this->factories[$name])
            : $this->container->build(Items::class, ['name' => $name]);

        if (!$contentType instanceof ContentType) {
            throw new UnexpectedValueException(sprintf('Invalid content type "%s": expected an instance of %s, %s given', $name, ContentType::class, get_debug_type($contentType)));
        }

        return $this->contentTypes[$name] = $contentType;
    }
}
