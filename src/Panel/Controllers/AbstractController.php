<?php

namespace Formwork\Panel\Controllers;

use Formwork\Controllers\AbstractController as BaseAbstractController;
use Formwork\Http\RedirectResponse;
use Formwork\Http\ResponseStatus;
use Formwork\Http\Session\CsrfToken;
use Formwork\Panel\Modals\Modal;
use Formwork\Panel\Panel;
use Formwork\Services\Container;
use Formwork\Site;
use Formwork\Translations\Translations;
use Stringable;

abstract class AbstractController extends BaseAbstractController
{
    public function __construct(
        private Container $container,
        protected readonly CsrfToken $csrfToken,
        protected readonly Translations $translations,
        protected readonly Site $site,
        protected readonly Panel $panel,
    ) {
        $this->container->call(parent::__construct(...));
    }

    /**
     * Get translated string by key
     */
    protected function translate(string $key, int|float|string|Stringable ...$arguments): string
    {
        return $this->translations->getCurrent()->translate($key, ...$arguments);
    }

    /**
     * Get if current user has a permission
     */
    protected function hasPermission(string $permission): bool
    {
        return $this->panel->user()->permissions()->has($permission);
    }

    /**
     * Load a modal to be rendered later
     */
    protected function modal(string $name): Modal
    {
        $this->panel->modals()->add($name);

        /** @var Modal */
        return $this->panel->modals()->get($name);
    }

    /**
     * Create a redirect response to the referer page, if it is a page of the panel
     *
     * @param array<string, string> $headers
     */
    protected function redirectToReferer(
        ResponseStatus $responseStatus = ResponseStatus::Found,
        array $headers = [],
        string $default = '/',
        ?string $base = null,
    ): RedirectResponse {
        return parent::redirectToReferer($responseStatus, $headers, $default, $base ?? $this->panel->root());
    }

    /**
     * Render a view
     *
     * @param array<string, mixed> $data
     */
    protected function view(string $name, array $data = []): string
    {
        return parent::view($name, [...$this->sharedVars(), ...$data]);
    }

    /**
     * Return the variables available in every panel view
     *
     * @return array<string, mixed>
     */
    protected function sharedVars(): array
    {
        return [
            'location'  => $this->name,
            'site'      => $this->site,
            'panel'     => $this->panel,
            'csrfToken' => $this->csrfToken->get($this->panel->csrfTokenName(), autoGenerate: true),
        ];
    }
}
