<?php

namespace Formwork\Panel;

use Formwork\App;
use Formwork\Assets\Assets;
use Formwork\Config\Config;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\Dynamic\DynamicFieldVars;
use Formwork\Files\File;
use Formwork\Files\FileUriGenerator;
use Formwork\Languages\Languages;
use Formwork\Log\Logger;
use Formwork\Log\LoggerManager;
use Formwork\Panel\Controllers\ErrorsController;
use Formwork\Panel\Events\PanelLoggedInEvent;
use Formwork\Panel\Modals\ModalFactory;
use Formwork\Panel\Modals\Modals;
use Formwork\Plugins\Plugins;
use Formwork\Router\Events\RoutesAfterLoadEvent;
use Formwork\Router\Events\RoutesLoadEvent;
use Formwork\Router\Router;
use Formwork\Router\UriGenerator;
use Formwork\Schemes\Schemes;
use Formwork\Services\Attributes\Service;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Site;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\View\ViewFactory;

/**
 * @since 3.0.0
 */
final class PanelServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(ModalFactory::class);

        $container->define(Modals::class);

        $container->define(PendingLogin::class)
            ->parameter('duration', static fn(Config $config) => $config->getInt('system.authentication.pendingLogin.duration'));

        $container->define(AccessGuard::class);

        $container->define('logger.panel', static fn(LoggerManager $loggerManager) => $loggerManager->get('panel'));

        $container->define(Panel::class)
            ->onResolved($this->addListeners(...))
            ->onResolved($this->addResources(...))
            ->onResolved($this->setLanguage(...))
            ->onResolved($this->replaceErrorsController(...));

        $container->onResolved(FileUriGenerator::class, $this->addFileUris(...));

        $container->onResolved(DynamicFieldVars::class, static fn(DynamicFieldVars $dynamicFieldVars, Config $config) => $dynamicFieldVars->add(require FileSystem::joinPaths($config->getString('system.panel.path'), 'fields/dynamic/vars.php')));
    }

    public function boot(App $app): void
    {
        $app->events()->on('routesLoad', function (RoutesLoadEvent $routesLoadEvent) use ($app): void {
            $this->loadRoutes($routesLoadEvent->router(), $app->config(), $app->plugins());
        });

        $app->events()->on('routesAfterLoad', function (RoutesAfterLoadEvent $routesAfterLoadEvent) use ($app): void {
            $this->excludeFilters($routesAfterLoadEvent->router(), $app->config());
        });
    }

    private function loadRoutes(Router $router, Config $config, Plugins $plugins): void
    {
        if (!$config->getBool('system.panel.enabled')) {
            return;
        }

        $prefix = Str::wrap($config->getString('system.panel.root'), '/');

        // Plugin routes go before the panel ones, which end with a catch-all route
        $plugins->loadRoutes($router, 'panel', $prefix);

        $router->loadFromFile($config->getString('system.routes.files.panel'), $prefix);
    }

    /**
     * Do not apply to the panel the filters of the site: it has its own ones, and its language does not depend on the address
     */
    private function excludeFilters(Router $router, Config $config): void
    {
        if (!$config->getBool('system.panel.enabled')) {
            return;
        }

        foreach (['request.validateSize', 'request.validateCsrf', 'language'] as $name) {
            $router->filters()->get($name)?->except($config->getString('system.panel.root'));
        }
    }

    /**
     * Add the URIs of the files served by the panel
     */
    private function addFileUris(FileUriGenerator $fileUriGenerator, Config $config, UriGenerator $uriGenerator): void
    {
        $fileUriGenerator->add(
            $config->getString('system.users.paths.images'),
            static fn(File $file): string => $uriGenerator->route('panel.users.images', ['image' => rawurlencode(basename($file->path()))]),
        );

        $assetsPath = $config->getString('system.panel.paths.assets');

        $fileUriGenerator->add(
            $assetsPath,
            // Slashes are restored after encoding, since they separate the segments of the path
            static fn(File $file): string => $uriGenerator->path(Path::join([$config->getString('system.panel.root'), 'assets', str_replace('%2F', '/', rawurlencode(Path::makeRelative($file->path(), $assetsPath)))])),
        );
    }

    private function addListeners(EventDispatcher $eventDispatcher, AccessGuard $accessGuard, #[Service('logger.panel')] Logger $logger): void
    {
        $eventDispatcher->on('routeActionResolved', $accessGuard->check(...));

        $eventDispatcher->on('panelLoggedIn', static function (PanelLoggedInEvent $panelLoggedInEvent) use ($logger): void {
            $logger->info('Panel user {username} logged in', ['username' => $panelLoggedInEvent->user()->username()]);
        });
    }

    private function addResources(Panel $panel, Config $config, Container $container, ViewFactory $viewFactory, Assets $assets, Schemes $schemes, Translations $translations): void
    {
        $viewFactory->setResolutionPaths(['panel' => $config->getString('system.views.paths.panel')]);
        $viewFactory->setMethods($container->call(require $config->getString('system.views.methods.panel')));

        $assets->setResolutionPaths(['panel' => [
            'path' => $config->getString('system.panel.paths.assets'),
            'uri'  => $panel->uri('/assets/'),
        ]]);

        $schemes->loadFromPath($config->getString('system.schemes.paths.panel'));

        $translations->loadFromPath($config->getString('system.translations.paths.panel'));
    }

    private function setLanguage(Panel $panel, Config $config, Container $container, Translations $translations): void
    {
        // Resolve site and languages to avoid panel language to be changed after
        $container->get(Site::class);
        $container->get(Languages::class);

        $translations->setCurrent($panel->isLoggedIn() ? $panel->user()->language() : $config->getString('system.panel.translation'));
    }

    /**
     * Show the errors to logged in users with the controller of the panel
     */
    private function replaceErrorsController(Panel $panel, Container $container): void
    {
        if ($panel->isLoggedIn()) {
            $container->define(ErrorsController::class)
                ->alias(ErrorsControllerInterface::class);
        }
    }
}
