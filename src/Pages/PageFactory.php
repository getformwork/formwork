<?php

namespace Formwork\Pages;

use Formwork\Services\Container;

/**
 * Factory of pages
 */
final class PageFactory
{
    public function __construct(
        private Container $container,
    ) {}

    /**
     * Create a new Page instance
     *
     * @param array<string, mixed> $data
     * @param Pages|null           $pages Pages which the page belongs to, or `null` for the ones of the application
     */
    public function make(array $data = [], ?Pages $pages = null): Page
    {
        return $this->container->build(Page::class, ['data' => $data, 'pages' => $pages]);
    }
}
