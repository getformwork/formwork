<?php

namespace Formwork\Templates;

use Formwork\App;
use Formwork\Http\Exceptions\ResponseException;
use Formwork\Http\Response;
use Formwork\Http\Session\CsrfToken;
use Formwork\Schemes\Scheme;
use Formwork\Services\Container;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Formwork\View\Exceptions\RenderingException;
use Formwork\View\Renderer;
use Formwork\View\ViewFactory;
use Stringable;

/**
 * Represents the template of a page and renders it with variables
 */
class Template implements Stringable
{
    public function __construct(
        protected readonly string $name,
        protected readonly string $path,
        protected readonly Scheme $scheme,
        protected readonly App $app,
        protected readonly ViewFactory $viewFactory,
    ) {}

    public function __toString(): string
    {
        return $this->name;
    }

    /**
     * Get the template name
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Get the template scheme
     */
    public function scheme(): Scheme
    {
        return $this->scheme;
    }

    /**
     * Get the template title
     */
    public function title(): string
    {
        return $this->scheme->title();
    }

    /**
     * Get the template path
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Render the template
     *
     * @param array<string, mixed>      $vars
     * @param array<string, mixed>|null $controllerVars Variables from the controller, which is loaded if they are `null`
     *
     * @throws RenderingException If the controller returns something else or overrides the page or the template variables
     * @throws ResponseException  If the controller returns a response
     */
    public function render(array $vars = [], ?array $controllerVars = null): string
    {
        $controllerVars ??= $this->loadController($vars);

        $view = $this->viewFactory->make(
            $this->name,
            [...$this->sharedVars(), ...$vars, ...$controllerVars],
            $this->path,
        );

        return $view->render();
    }

    /**
     * Load the template controller, if it exists, and get its variables
     *
     * @internal
     *
     * @param array<string, mixed> $vars
     *
     * @throws RenderingException If the controller returns something else or overrides the page or the template variables
     * @throws ResponseException  If the controller returns a response
     *
     * @return array<string, mixed>
     */
    public function loadController(array $vars = []): array
    {
        $controllerFile = FileSystem::joinPaths($this->path, 'controllers', $this->name . '.php');

        if (!FileSystem::exists($controllerFile)) {
            return [];
        }

        $sharedVars = $this->sharedVars();
        $controllerVars = Renderer::load($controllerFile, [...$sharedVars, ...$vars], $this);

        // Functions and invokable objects get the variables by name and the services by type
        if (is_object($controllerVars) && is_callable($controllerVars)) {
            $controllerVars = $this->app->getService(Container::class)->call($controllerVars(...), [...$sharedVars, ...$vars]);
        }

        // Controllers without a return statement return `1` when included
        if ($controllerVars === null || $controllerVars === 1) {
            return [];
        }

        if ($controllerVars instanceof Response) {
            throw new ResponseException($controllerVars);
        }

        if (!is_array($controllerVars)) {
            throw new RenderingException(sprintf('The controller of the template "%s" must return an array of variables or a response, %s returned', $this->name, get_debug_type($controllerVars)));
        }

        if (($overridden = array_intersect(array_keys($controllerVars), ['page', ...array_keys($sharedVars)])) !== []) {
            throw new RenderingException(sprintf('The controller of the template "%s" cannot override the following variables: "%s"', $this->name, implode('", "', $overridden)));
        }

        return $controllerVars;
    }

    /**
     * Get the variables available in all the templates and their controllers
     *
     * @return array<string, mixed>
     */
    private function sharedVars(): array
    {
        return [
            'app'       => $this->app,
            'router'    => $this->app->router(),
            'site'      => $this->app->site(),
            'csrfToken' => $this->app->getService(CsrfToken::class),
            'user'      => $this->app->getService(Users::class)->current(),
        ];
    }
}
