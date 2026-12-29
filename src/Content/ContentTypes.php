<?php

namespace Formwork\Content;

use Closure;
use Formwork\Collections\AbstractCollection;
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
    private array $created = [];

    public function __construct(
        private readonly Container $container,
        private readonly Schemes $schemes,
    ) {}

    /**
     * Add a content type, replacing the one with the same name if already defined
     *
     * @param Closure $factory Function returning the content type, whose parameters are resolved from the services
     */
    public function add(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->created[$name]);
    }

    /**
     * Check if a content type is defined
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
     * Get a content type by name
     *
     * @throws InvalidArgumentException If the content type is not defined
     * @throws UnexpectedValueException If the service of the content type does not give an instance of `ContentType`
     *
     * @return ContentType<object, AbstractCollection<mixed>>
     */
    public function get(string $name): ContentType
    {
        if (isset($this->created[$name])) {
            return $this->created[$name];
        }

        if (!$this->has($name)) {
            throw new InvalidArgumentException(sprintf('Content type "%s" does not exist', $name));
        }

        $contentType = isset($this->factories[$name])
            ? $this->container->call($this->factories[$name])
            : $this->container->build(Entries::class, ['name' => $name]);

        if (!$contentType instanceof ContentType) {
            throw new UnexpectedValueException(sprintf('Invalid content type "%s": expected an instance of %s, %s given', $name, ContentType::class, get_debug_type($contentType)));
        }

        return $this->created[$name] = $contentType;
    }
}
