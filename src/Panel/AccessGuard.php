<?php

namespace Formwork\Panel;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Panel\Controllers\AuthenticationController;
use Formwork\Router\Events\RouteActionResolvedEvent;
use Formwork\Users\Users;
use Formwork\Utils\Str;

/**
 * @since 3.0.0
 */
final class AccessGuard
{
    public function __construct(
        private App $app,
        private Request $request,
        private Config $config,
        private Users $users,
    ) {}

    /**
     * Redirect to login, or to the registration of the first user, the panel routes that require a logged in user
     */
    public function check(RouteActionResolvedEvent $routeActionResolvedEvent): void
    {
        $route = $routeActionResolvedEvent->route();

        if ($route->getPrefix() !== Str::wrap($this->config->getString('system.panel.root'), '/')) {
            return;
        }

        if ($this->users->loggedIn() !== null) {
            return;
        }

        if ($this->users->count() === 0) {
            // Register panel if no user exists

            if (!$this->request->isLocalhost()) {
                $routeActionResolvedEvent->setAction(fn() => new RedirectResponse($this->app->uri()->path('/')));
                return;
            }

            if (!in_array($route->getName(), ['panel.register', 'panel.assets'], true)) {
                $routeActionResolvedEvent->setAction(fn() => new RedirectResponse($this->app->uri()->route('panel.register')));
            }
        } else {
            // Redirect to login if user is not logged in

            if (in_array($route->getName(), ['panel.login', 'panel.logout', 'panel.assets'], true)) {
                return;
            }

            // The current step of a pending login is reachable before the user is logged in
            if ($route->getName() === new PendingLogin($this->request->session(), $this->users, $this->config->getInt('system.authentication.pendingLogin.duration'))->step()) {
                return;
            }

            $this->request->session()->set(AuthenticationController::SESSION_REDIRECT_KEY, $this->app->getService(Panel::class)->route());
            $routeActionResolvedEvent->setAction(fn() => new RedirectResponse($this->app->uri()->route('panel.login')));
        }
    }
}
