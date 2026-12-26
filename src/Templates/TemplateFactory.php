<?php

namespace Formwork\Templates;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Http\Session\CsrfToken;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Users\Users;

/**
 * Creates templates from their name
 */
final class TemplateFactory
{
    public function __construct(
        private Container $container,
        private App $app,
        private Config $config,
        private Schemes $schemes,
    ) {}

    /**
     * Create a new Template instance
     *
     * @param Scheme|null $scheme Scheme of the contents rendered by the template, or `null` for the one of the pages with the same name
     */
    public function make(string $name, ?Scheme $scheme = null): Template
    {
        $path = $this->config->getString('system.templates.path');

        return $this->container->build(Template::class, [
            'name'    => $name,
            'path'    => $path,
            'methods' => [],
            'vars'    => [
                'app'       => $this->app,
                'router'    => $this->app->router(),
                'site'      => $this->app->site(),
                'csrfToken' => $this->app->getService(CsrfToken::class),
                'user'      => $this->app->getService(Users::class)->loggedIn(),
            ],
            'scheme' => $scheme ?? $this->schemes->get("pages.{$name}"),
        ]);
    }
}
