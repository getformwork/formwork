<?php

namespace Formwork\Content;

use Closure;
use Formwork\Collections\AbstractCollection;
use Formwork\Services\Container;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Types of content available, by name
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
        return isset($this->factories[$name]);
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

        $contentType = $this->container->call($this->factories[$name]);

        if (!$contentType instanceof ContentType) {
            throw new UnexpectedValueException(sprintf('Invalid content type "%s": expected an instance of %s, %s given', $name, ContentType::class, get_debug_type($contentType)));
        }

        return $this->contentTypes[$name] = $contentType;
    }
}
