<?php

namespace Formwork\Panel\Controllers;

use Formwork\Http\JsonResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Parsers\Yaml;
use Formwork\Plugins\Events\PluginDisabledEvent;
use Formwork\Plugins\Events\PluginEnabledEvent;
use Formwork\Plugins\Events\PluginOptionsSavedEvent;
use Formwork\Plugins\Exceptions\PluginInitializationException;
use Formwork\Plugins\Plugin;
use Formwork\Plugins\Plugins;
use Formwork\Router\RouteParams;
use Formwork\Users\Attributes\Permission;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;

/**
 * @since 2.3.0
 */
final class PluginsController extends AbstractController
{
    /**
     * Regex matching config interpolation sequences, like `${system.panel.path}`
     */
    private const string CONFIG_INTERPOLATION_REGEX = '/\$\{[%a-z._]+\}/i';

    /**
     * Plugins@index action
     */
    #[Permission('panel.plugins')]
    public function index(): Response
    {
        if ($this->app->plugins()->isEmpty()) {
            return $this->forward(ErrorsController::class, 'notFound');
        }

        return new Response($this->view('@panel.plugins.index', [
            'title'   => $this->translate('panel.plugins.plugins'),
            'plugins' => $this->app->plugins()->sortBy('manifest.title'),
        ]));
    }

    /**
     * Plugins@plugin action
     */
    #[Permission('panel.plugins')]
    public function plugin(RouteParams $routeParams, Plugins $plugins): Response
    {
        $name = Str::toCamelCase($routeParams->get('id'));

        if (($plugin = $plugins->get($name)) === null) {
            return $this->forward(ErrorsController::class, 'notFound');
        }

        $fields = $plugin->scheme()->fields();

        $fields->setValues($this->pluginOptions($plugin));

        $form = $this->form('plugin-options', $fields)
            ->processRequest($this->request);

        if ($form->isSubmitted()) {
            if (!$form->isValid()) {
                $this->panel->notify($this->translate('panel.plugins.plugin.cannotSave.invalidFields'), 'error');
            } else {
                $options = $this->updatePluginsOptions($plugin, $form->data()->toArray());
                $this->events->dispatch(new PluginOptionsSavedEvent($plugin, $options));
                $this->panel->notify($this->translate('panel.plugins.plugin.saved'), 'success');
                return $this->redirect($this->generateRoute('panel.plugins.plugin', $routeParams->toArray()));
            }
        }

        return new Response($this->view('@panel.plugins.plugin', [
            'title'  => $plugin->manifest()->title() ?? $plugin->name(),
            'plugin' => $plugin,
            'fields' => $form->fields()->filterBy('name', '!==', 'enabled'),
            ...$this->getPreviousAndNextPlugin($plugin),
        ]), $form->getResponseStatus());
    }

    /**
     * Plugins@enable action
     */
    #[Permission('panel.plugins')]
    public function enable(RouteParams $routeParams, Plugins $plugins): JsonResponse
    {
        $name = Str::toCamelCase($routeParams->get('id'));

        if (($plugin = $plugins->get($name)) === null) {
            return JsonResponse::error($this->translate('panel.plugins.plugin.notFound'), ResponseStatus::NotFound);
        }

        $fields = $plugin->scheme()->fields();

        $fields->setValues($this->pluginOptions($plugin));

        if (!$fields->isValid()) {
            return JsonResponse::error($this->translate('panel.plugins.plugin.cannotSave.invalidFields'), ResponseStatus::UnprocessableEntity);
        }

        $this->togglePluginStatus($plugin, true);

        try {
            $plugins->initialize($name);
        } catch (PluginInitializationException) {
            $this->togglePluginStatus($plugin, false);
            return JsonResponse::error($this->translate('panel.plugins.plugin.cannotEnable.initializationError'), ResponseStatus::InternalServerError);
        }

        // Dispatched after the initialization, so that the plugin receives it too
        $this->events->dispatch(new PluginEnabledEvent($plugin));

        $this->panel->notify($this->translate('panel.plugins.plugin.enabled'), 'success');
        return JsonResponse::success($this->translate('panel.plugins.plugin.enabled'));
    }

    /**
     * Plugins@disable action
     */
    #[Permission('panel.plugins')]
    public function disable(RouteParams $routeParams, Plugins $plugins): JsonResponse
    {
        $name = Str::toCamelCase($routeParams->get('id'));

        if (($plugin = $plugins->get($name)) === null) {
            return JsonResponse::error($this->translate('panel.plugins.plugin.notFound'), ResponseStatus::NotFound);
        }

        $this->togglePluginStatus($plugin, false);

        $this->events->dispatch(new PluginDisabledEvent($plugin));

        $this->panel->notify($this->translate('panel.plugins.plugin.disabled'), 'success');
        return JsonResponse::success($this->translate('panel.plugins.plugin.disabled'));
    }

    private function togglePluginStatus(Plugin $plugin, bool $enabled): void
    {
        $this->updatePluginsOptions($plugin, ['enabled' => $enabled]);
    }

    /**
     * Get the options of a plugin, whose defaults are loaded in the config only if it is enabled
     *
     * @return array<string, mixed>
     */
    private function pluginOptions(Plugin $plugin): array
    {
        $options = $this->config->getArray("plugins.{$plugin->name()}", []);

        return $plugin->isInitialized() ? $options : Arr::extend($plugin->defaultConfig(), $options);
    }

    /**
     * Update plugin options in its config file and return the saved ones
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function updatePluginsOptions(Plugin $plugin, array $data): array
    {
        $configPath = $this->app->rootPath() . '/site/config/plugins';
        $path = FileSystem::joinPaths($configPath, Path::resolve("{$plugin->id()}.yaml", '/', DIRECTORY_SEPARATOR));

        // The options are read from the file and not from the config, where the references are already resolved
        $options = FileSystem::isFile($path, assertExists: false) ? Yaml::parseFile($path) : [];

        // Replace with form data so removed array keys are not retained, escaping
        // interpolation sequences so that they are not resolved as config references
        foreach ($this->escapeConfigValues($data) as $key => $value) {
            Arr::set($options, $key, $value);
        }

        // Keep only the overrides of the plugin defaults
        $options = Arr::exclude($options, $plugin->defaultConfig());

        if (!FileSystem::isDirectory($configPath . '/', assertExists: false)) {
            FileSystem::createDirectory($configPath . '/');
        }

        Yaml::encodeToFile($options, $path);

        return $options;
    }

    /**
     * Get previous and next plugin of a given plugin
     *
     * @return array{previousPlugin: ?Plugin, nextPlugin: ?Plugin}
     */
    private function getPreviousAndNextPlugin(Plugin $plugin): array
    {
        $plugins = $this->app->plugins()->sortBy('manifest.title');

        $pluginIndex = $plugins->indexOf($plugin);

        return [
            'previousPlugin' => $plugins->nth($pluginIndex - 1),
            'nextPlugin'     => $plugins->nth($pluginIndex + 1),
        ];
    }

    /**
     * Escape the interpolation sequences in config values, so that they are kept literally when the config is resolved
     *
     * @template T of array<mixed>
     *
     * @param T $data
     *
     * @return T
     */
    private function escapeConfigValues(array $data): array
    {
        array_walk_recursive($data, function (&$value): void {
            if (is_string($value)) {
                $value = (string) preg_replace(self::CONFIG_INTERPOLATION_REGEX, '\\\$0', $value);
            }
        });
        return $data;
    }
}
