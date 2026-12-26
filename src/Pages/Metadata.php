<?php

namespace Formwork\Pages;

use Formwork\Utils\Str;
use Stringable;

/**
 * Represents a metadata of a page or of the site, such as a meta tag
 */
class Metadata implements Stringable
{
    /**
     * List of metadata names that are http-equiv directives
     *
     * @var list<string>
     */
    protected const array HTTP_EQUIV_NAMES = ['content-type', 'default-style', 'refresh'];

    /**
     * Metadata name
     */
    protected string $name;

    /**
     * Metadata prefix
     */
    protected ?string $prefix = null;

    public function __construct(
        string $name,
        protected string $content,
    ) {
        $this->name = strtolower($name);
        if (!str_contains($name, ':') || ($prefix = strtolower(Str::before($name, ':'))) === '') {
            return;
        }

        $this->prefix = $prefix;
    }

    public function __toString(): string
    {
        return $this->content();
    }

    /**
     * Return metadata name
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Return whether the metadata is a charset declaration
     */
    public function isCharset(): bool
    {
        return $this->name === 'charset';
    }

    /**
     * Return whether the metadata is an http-equiv directive
     */
    public function isHTTPEquiv(): bool
    {
        return in_array($this->name, self::HTTP_EQUIV_NAMES, true);
    }

    /**
     * Return metadata content
     */
    public function content(): string
    {
        return $this->content;
    }

    /**
     * Return metadata prefix
     */
    public function prefix(): ?string
    {
        return $this->prefix;
    }

    /**
     * Return whether the metadata has a prefix (e.g. `twitter` for `twitter:card`, `og` for `og:image`)
     */
    public function hasPrefix(): bool
    {
        return $this->prefix !== null;
    }
}
