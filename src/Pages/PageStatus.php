<?php

namespace Formwork\Pages;

use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Pages\Exceptions\PageNotFoundException;

/**
 * Interface for the statuses which pages can have in addition to `draft`, `published` and `scheduled`
 *
 * The panel displays it with the translation of `page.status.<name>`
 *
 * @since 3.0.0
 */
interface PageStatus
{
    /**
     * Get the name of the status, as written in the content files
     */
    public function name(): string;

    /**
     * Return whether the pages with this status are considered published, so that they are in lists and menus
     *
     * It must be the same for all the visitors, since the results of queries are cached
     */
    public function isPublished(): bool;

    /**
     * Get the response to a visitor opening a page, e.g. a form asking for a password, or `null` to display the page
     *
     * It is called also for the files of the page, except for the users logged in to the panel
     *
     * @throws PageNotFoundException If the visitor should see the error page
     */
    public function respond(Page $page, Request $request): ?Response;

    /**
     * Return whether the pages can be cached, which must not happen if they are not the same for all the visitors
     *
     * `respond()` is not called when a page is served from the cache
     */
    public function isCacheable(): bool;
}
