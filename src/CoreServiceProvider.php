<?php

namespace Formwork;

use Formwork\Assets\Assets;
use Formwork\Commands\Commands;
use Formwork\Commands\ServeCommand;
use Formwork\Config\Config;
use Formwork\Config\ConfigLoader;
use Formwork\Controllers\ErrorsController;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Request;
use Formwork\Http\Session\CsrfToken;
use Formwork\Http\Session\Session;
use Formwork\Log\Logger;
use Formwork\Plugins\PluginFactory;
use Formwork\Plugins\Plugins;
use Formwork\Router\Router;
use Formwork\Router\UriGenerator;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use Formwork\View\ViewFactory;
use Throwable;

/**
 * Registers the core services of Formwork
 *
 * @since 3.0.0
 */
final class CoreServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(EventDispatcher::class);

        // The request is already defined when the app handles a given one
        if (!$container->has(Request::class)) {
            $container->define(Request::class, Request::fromGlobals(...));
        }

        $container->define(Session::class, static fn(Request $request) => $request->session());

        $container->define(Config::class, static fn(App $app, Request $request) => new ConfigLoader($request, $app->rootPath(), $app->systemPath(), App::VERSION)->load());

        $container->define(ViewFactory::class)
            ->parameter('resolutionPaths', static fn(Config $config) => ['system' => $config->getString('system.views.paths.system')])
            ->parameter('methods', static fn(Container $container, Config $config) => $container->call(require $config->getString('system.views.methods.system')));

        $container->define(ErrorsController::class)
            ->alias(ErrorsControllerInterface::class);

        $container->define(CsrfToken::class);

        $container->define(Router::class);

        $container->define(UriGenerator::class);

        $container->define(Translations::class)
            ->onResolved($this->loadTranslations(...));

        $container->define(Assets::class)
            ->onResolved($this->configureAssets(...));

        $container->define(Commands::class);

        $container->define(PluginFactory::class);

        $container->define(Plugins::class)
            ->onResolved($this->loadPlugins(...));
    }

    public function boot(App $app): void
    {
        $config = $app->config();

        date_default_timezone_set($config->getString('system.date.timezone'));

        $session = $app->request()->session();
        $session->setPath($config->getString('system.session.path'));
        $session->setDuration($config->getInt('system.session.duration'));

        $app->commands()->add('serve', ServeCommand::class, 'Start Formwork development server');
    }

    private function loadTranslations(Translations $translations, Config $config): void
    {
        $translations->loadFromPath($config->getString('system.translations.paths.system'));

        if (FileSystem::isDirectory($sitePath = $config->getString('system.translations.paths.site'), assertExists: false)) {
            $translations->loadFromPath($sitePath);
        }
    }

    /**
     * Configure the namespace of template assets
     */
    private function configureAssets(Assets $assets, Config $config, UriGenerator $uriGenerator): void
    {
        $assets->setResolutionPaths([
            'template' => [
                'path' => FileSystem::joinPaths($config->getString('system.templates.path'), 'assets'),
                'uri'  => $uriGenerator->path('/site/templates/assets/'),
            ],
        ]);
    }

    private function loadPlugins(Plugins $plugins, Config $config, Container $container): void
    {
        if (!$config->getBool('system.plugins.enabled')) {
            return;
        }

        $path = $config->getString('system.plugins.path');

        if (!FileSystem::isDirectory($path, assertExists: false)) {
            return;
        }

        foreach (FileSystem::listDirectories($path) as $directory) {
            try {
                $plugins->load(Str::toCamelCase($directory), FileSystem::joinPaths($path, $directory));
            } catch (Throwable $throwable) {
                $this->logInvalidPlugin($container, $directory, $throwable);
            }
        }
    }

    /**
     * Log why a plugin has been skipped
     */
    private function logInvalidPlugin(Container $container, string $id, Throwable $throwable): void
    {
        try {
            $container->get(Logger::class)->warning('Plugin "{plugin}" skipped: {reason}', [
                'plugin' => $id,
                'reason' => $throwable->getMessage(),
                'file'   => "{$throwable->getFile()}:{$throwable->getLine()}",
            ]);
        } catch (Throwable) {
            // Invalid plugins should not bring the site down, even if the log cannot be written
        }
    }
}
