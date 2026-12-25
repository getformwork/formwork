<?php

namespace Formwork\Services\Providers;

use Formwork\Assets\Assets;
use Formwork\Cms\App;
use Formwork\Cms\Events\RoutesLoadEvent;
use Formwork\Cms\Site;
use Formwork\Config\Config;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Languages\Languages;
use Formwork\Log\Logger;
use Formwork\Log\LoggerManager;
use Formwork\Panel\AccessGuard;
use Formwork\Panel\Controllers\ErrorsController;
use Formwork\Panel\Events\PanelLoggedInEvent;
use Formwork\Panel\Modals\ModalFactory;
use Formwork\Panel\Modals\Modals;
use Formwork\Panel\Panel;
use Formwork\Panel\PendingLogin;
use Formwork\Plugins\Plugins;
use Formwork\Router\Router;
use Formwork\Schemes\Schemes;
use Formwork\Services\Attributes\Service;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Translations\Translations;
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
    }

    public function boot(App $app): void
    {
        $app->events()->on('routesLoad', function (RoutesLoadEvent $routesLoadEvent) use ($app): void {
            $this->loadRoutes($routesLoadEvent->router(), $app->config(), $app->plugins());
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
