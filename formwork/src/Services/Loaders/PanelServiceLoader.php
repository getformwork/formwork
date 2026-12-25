<?php

namespace Formwork\Services\Loaders;

use Formwork\Assets\Assets;
use Formwork\Cms\App;
use Formwork\Cms\Site;
use Formwork\Config\Config;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Languages\Languages;
use Formwork\Log\Logger;
use Formwork\Log\LoggerManager;
use Formwork\Panel\Controllers\AuthenticationController;
use Formwork\Panel\Controllers\ErrorsController;
use Formwork\Panel\Events\PanelLoggedInEvent;
use Formwork\Panel\Modals\ModalFactory;
use Formwork\Panel\Modals\Modals;
use Formwork\Panel\Panel;
use Formwork\Panel\PendingLogin;
use Formwork\Router\Events\RouteActionResolvedEvent;
use Formwork\Schemes\Schemes;
use Formwork\Services\Attributes\Service;
use Formwork\Services\Container;
use Formwork\Services\DefinitionAwareServiceLoaderInterface;
use Formwork\Services\ResolutionAwareServiceLoaderInterface;
use Formwork\Translations\Translations;
use Formwork\Users\Users;
use Formwork\Utils\Str;
use Formwork\View\ViewFactory;

final class PanelServiceLoader implements DefinitionAwareServiceLoaderInterface, ResolutionAwareServiceLoaderInterface
{
    public function __construct(
        private App $app,
        #[Service('logger.panel')]
        private Logger $logger,
        private EventDispatcher $eventDispatcher,
        private Request $request,
        private Config $config,
        private ViewFactory $viewFactory,
        private Translations $translations,
        private Schemes $schemes,
        private Users $users,
        private Assets $assets,
    ) {}

    /**
     * @since 2.4.0
     */
    public static function onDefined(Container $container): void
    {
        $container->define('logger.panel', static fn(LoggerManager $loggerManager) => $loggerManager->get('panel'));
    }

    public function load(Container $container): Panel
    {
        $container->define(ModalFactory::class);
        $container->define(Modals::class);
        $container->define(PendingLogin::class)
            ->parameter('duration', $this->config->getInt('system.authentication.pendingLogin.duration'));

        $this->eventDispatcher->on('routeActionResolved', $this->onRouteActionResolved(...));

        $this->eventDispatcher->on('panelLoggedIn', $this->onPanelLoggedIn(...));

        return $container->build(Panel::class);
    }

    /**
     * @param Panel $service
     */
    public function onResolved(object $service, Container $container): void
    {
        $this->viewFactory->setResolutionPaths(['panel' => $this->config->getString('system.views.paths.panel')]);
        $this->viewFactory->setMethods($container->call(require $this->config->getString('system.views.methods.panel')));

        $this->assets->setResolutionPaths(['panel' => [
            'path' => $this->config->getString('system.panel.paths.assets'),
            'uri'  => $service->uri('/assets/'),
        ]]);

        $this->schemes->loadFromPath($this->config->getString('system.schemes.paths.panel'));

        $this->translations->loadFromPath($this->config->getString('system.translations.paths.panel'));

        // Resolve site and languages to avoid panel language to be changed after
        $container->get(Site::class);
        $container->get(Languages::class);

        if ($service->isLoggedIn()) {
            $this->translations->setCurrent($service->user()->language());
        } else {
            $this->translations->setCurrent($this->config->getString('system.panel.translation'));
        }

        if ($service->isLoggedIn()) {
            $container->define(ErrorsController::class)
                ->alias(ErrorsControllerInterface::class)
                ->lazy(false);
        }
    }

    private function onPanelLoggedIn(PanelLoggedInEvent $panelLoggedInEvent): void
    {
        $this->logger->info('Panel user {username} logged in', ['username' => $panelLoggedInEvent->user()->username()]);
    }

    private function onRouteActionResolved(RouteActionResolvedEvent $routeActionResolvedEvent): void
    {
        $route = $routeActionResolvedEvent->route();

        if ($route->getPrefix() !== Str::wrap($this->config->getString('system.panel.root'), '/')) {
            return;
        }

        if ($this->users->isEmpty()) {
            // Register panel if no user exists

            if (!$this->request->isLocalhost()) {
                $routeActionResolvedEvent->setAction(fn() => new RedirectResponse($this->app->uri()->path('/')));
                return;
            }

            if (!in_array($route->getName(), ['panel.register', 'panel.assets'], true)) {
                $routeActionResolvedEvent->setAction(fn() => new RedirectResponse($this->app->uri()->route('panel.register')));
            }
        } elseif (!$this->users->loggedIn()) {
            // Redirect to login if user is not logged in

            if (in_array($route->getName(), ['panel.login', 'panel.logout', 'panel.assets'], true)) {
                return;
            }

            // The current step of a pending login is reachable before the user is logged in
            if ($route->getName() === (new PendingLogin($this->request->session(), $this->users, $this->config->getInt('system.authentication.pendingLogin.duration')))->step()) {
                return;
            }

            $this->request->session()->set(AuthenticationController::SESSION_REDIRECT_KEY, $this->app->panel()->route());
            $routeActionResolvedEvent->setAction(fn() => new RedirectResponse($this->app->uri()->route('panel.login')));
        }
    }
}
