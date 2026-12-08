<?php

namespace Formwork\Panel\Controllers;

use Formwork\Cms\Site;
use Formwork\Controllers\AbstractController as BaseAbstractController;
use Formwork\Panel\Modals\Modal;
use Formwork\Panel\Panel;
use Formwork\Security\CsrfToken;
use Formwork\Services\Container;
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
     * Render a view
     *
     * @param array<string, mixed> $data
     */
    protected function view(string $name, array $data = []): string
    {
        return parent::view($name, [...$this->defaults(), ...$data]);
    }

    /**
     * Render the actions of a group, e.g. to send them with the data of an item added by the panel scripts
     *
     * @param array<string, mixed> $context  Variables the closures of the actions are called with
     * @param ?string              $instance Suffix of the ids of the dropdowns, which must be unique in the page
     *
     * @since 2.5.0
     */
    protected function renderActions(string $group, array $context = [], ?string $instance = null): string
    {
        return $this->view('@panel._actions', ['group' => $group, 'context' => $context, 'instance' => $instance]);
    }

    /**
     * Return default data passed to views
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'location'  => $this->name,
            'site'      => $this->site,
            'panel'     => $this->panel,
            'csrfToken' => $this->csrfToken->get($this->panel->getCsrfTokenName(), autoGenerate: true),
        ];
    }
}
