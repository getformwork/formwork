<?php

namespace Formwork\Templates;

use Formwork\Config\Config;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\SchemeFactory;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;

/**
 * Creates templates from their name
 */
final readonly class TemplateFactory
{
    public function __construct(
        private Container $container,
        private Config $config,
        private Schemes $schemes,
        private SchemeFactory $schemeFactory,
    ) {}

    /**
     * Create a new Template instance
     */
    public function make(string $name): Template
    {
        return $this->container->build(Template::class, [
            'name'   => $name,
            'path'   => $this->config->getString('system.templates.path'),
            'scheme' => $this->scheme($name),
        ]);
    }

    /**
     * Get the scheme of a template, which is based on the one of the pages if the template does not have its own
     */
    private function scheme(string $name): Scheme
    {
        $id = "pages.{$name}";

        return $this->schemes->has($id)
            ? $this->schemes->get($id)
            : $this->schemeFactory->make($id, ['title' => ucfirst(strtr($name, '-_', '  ')), 'extend' => 'pages.page']);
    }
}
