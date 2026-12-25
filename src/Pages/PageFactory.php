<?php

namespace Formwork\Pages;

use Formwork\Services\Container;

final class PageFactory
{
    public function __construct(
        private Container $container,
    ) {}

    /**
     * Create a new Page instance
     *
     * @param array<string, mixed> $data
     * @param PageContentType|null $contentType Content type the page belongs to, or `null` for the one of the application
     */
    public function make(array $data = [], ?PageContentType $contentType = null): Page
    {
        return $this->container->build(Page::class, ['data' => $data, 'contentType' => $contentType]);
    }
}
