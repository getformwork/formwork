<?php

namespace Formwork\Pages\Traits;

use Formwork\Site;
use Formwork\Utils\Path;

/**
 * Methods to get the URIs of a page
 */
trait PageUri
{
    /**
     * Get page route
     */
    abstract public function route(): ?string;

    /**
     * Get page canonical route
     */
    abstract public function canonicalRoute(): ?string;

    /**
     * Get the site the page belongs to
     */
    abstract public function site(): Site;

    /**
     * Return a URI relative to page
     */
    public function uri(string $path = '', bool|string $includeLanguage = true): string
    {
        return $this->site()->uri($this->pathFromSite($path), $includeLanguage);
    }

    /**
     * Get page absolute URI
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
