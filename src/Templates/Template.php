<?php

namespace Formwork\Templates;

use Closure;
use Formwork\App;
use Formwork\Content\Item;
use Formwork\Pages\Page;
use Formwork\Schemes\Scheme;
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
    /**
     * Times the current page can be changed while rendering, so that controllers cannot send to each other forever
     */
    private const int MAX_PAGE_CHANGES = 10;

    /**
     * Times the current page has been changed by the controllers being executed
     */
    private static int $pageChanges = 0;

    /**
     * @param array<string, mixed>   $vars
     * @param array<string, Closure> $methods
     */
    public function __construct(
        protected string $name,
        protected array $vars,
        protected string $path,
        protected array $methods,
        protected Scheme $scheme,
        protected App $app,
        protected ViewFactory $viewFactory,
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
     * @param array<string, mixed> $vars
     *
     * @throws RenderingException If the `page` variable is missing from the vars array
     * @throws RenderingException If the current page becomes invalid after controller execution
     */
    public function render(array $vars = []): string
    {
        /** @var Item|Page|null $displayed */
        $displayed = $vars['page'] ?? $vars['item'] ?? null;

        $isCurrent = $displayed?->isCurrent() ?? false;

        $controllerVars = $this->loadController($vars) ?? [];

        // Render correct page if the controller has changed the current one
        if ($isCurrent && !$displayed->isCurrent()) {
            return $this->renderCurrentPage();
        }

        $view = $this->viewFactory->make(
            $this->name,
            [...$this->vars, ...$vars, ...$controllerVars],
            $this->path,
            [...$this->methods],
        );

        return $view->render();
    }

    /**
     * Load the template controller, if it exists
     *
     * @param array<string, mixed> $vars
     *
     * @throws RenderingException If the controller does not return an array or overrides the page or the template variables
     *
     * @return array<string, mixed>|null
     */
    protected function loadController(array $vars = []): ?array
    {
        $controllerFile = FileSystem::joinPaths($this->path, 'controllers', $this->name . '.php');

        if (!FileSystem::exists($controllerFile)) {
            return null;
        }

        $controllerVars = Renderer::load($controllerFile, [...$this->vars, ...$vars], $this);

        // Controllers without a return statement return `1` when included
        if ($controllerVars === null || $controllerVars === 1) {
            return null;
        }

        if (!is_array($controllerVars)) {
            throw new RenderingException(sprintf('The controller of the template "%s" must return an array of variables, %s returned', $this->name, get_debug_type($controllerVars)));
        }

        if (($overridden = array_intersect(array_keys($controllerVars), ['page', ...(isset($vars['item']) ? ['item'] : []), ...array_keys($this->vars)])) !== []) {
            throw new RenderingException(sprintf('The controller of the template "%s" cannot override the following variables: "%s"', $this->name, implode('", "', $overridden)));
        }

        return $controllerVars;
    }

    /**
     * Render the page set as the current one by the controller
     *
     * @throws RenderingException If there is no current page or if it keeps being changed
     */
    private function renderCurrentPage(): string
    {
        if (self::$pageChanges >= self::MAX_PAGE_CHANGES) {
            throw new RenderingException('The current page is changed too many times by the controllers of the templates');
        }

        self::$pageChanges++;

        try {
            return $this->app->currentPage()?->render() ?? throw new RenderingException('Invalid current page');
        } finally {
            self::$pageChanges--;
        }
    }
}
