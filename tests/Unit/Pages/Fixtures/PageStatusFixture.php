<?php

namespace Formwork\Tests\Unit\Pages\Fixtures;

use Closure;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Pages\Page;
use Formwork\Pages\Status\PageStatusInterface;

final readonly class PageStatusFixture implements PageStatusInterface
{
    /**
     * @param (Closure(Page, Request): ?Response)|null $respond
     */
    public function __construct(
        private string $name,
        private bool $isPublished = true,
        private bool $isCacheable = false,
        private ?Closure $respond = null,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function isPublished(): bool
    {
        return $this->isPublished;
    }

    public function respond(Page $page, Request $request): ?Response
    {
        return $this->respond !== null ? ($this->respond)($page, $request) : null;
    }

    public function isCacheable(): bool
    {
        return $this->isCacheable;
    }
}
