<?php

namespace Formwork\Pages\Traits;

use Formwork\Site;
use Formwork\Utils\Path;

/**
 * Generates the URIs of a page
 */
trait PageUri
{
    /**
     * Get the page route
     */
    abstract public function route(): ?string;

    /**
     * Get the page canonical route
     */
    abstract public function canonicalRoute(): ?string;

    /**
     * Get the site the page belongs to
     */
    abstract public function site(): Site;

    /**
     * Return a URI relative to the page
     */
    public function uri(string $path = '', bool|string $includeLanguage = true): string
    {
        return $this->site()->uri($this->pathFromSite($path), $includeLanguage);
    }

    /**
     * Get the page absolute URI
     */
    public function absoluteUri(string $path = '', bool|string $includeLanguage = true): string
    {
        return $this->site()->absoluteUri($this->pathFromSite($path), $includeLanguage);
    }

    /**
     * Get a path relative to the site from one relative to the page
     */
    private function pathFromSite(string $path): string
    {
        return Path::join([$this->canonicalRoute() ?? (string) $this->route(), $path]);
    }
}
