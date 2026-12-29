<?php

namespace Formwork\Users;

use Formwork\App;
use Formwork\Authentication\Authenticator;
use Formwork\Authentication\RateLimiter;
use Formwork\Config\Config;
use Formwork\Content\ContentTypes;
use Formwork\Content\Store\YamlStore;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Data\Registry;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Router\Events\RouteActionResolvedEvent;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Translations\Translations;
use Formwork\Users\Attributes\Permission;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use ReflectionFunction;

/**
 * Registers the services of users and authentication
 *
 * @since 3.0.0
 */
final class UsersServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(RoleCollection::class, $this->roles(...));

        $container->define(Users::class)
            ->parameter('name', 'users');

        $container->onResolved(ContentTypes::class, static fn(ContentTypes $contentTypes) => $contentTypes->add('users', static fn(Users $users): Users => $users));

        $container->define(UserPolicy::class);

        $container->define(RateLimiter::class)
            ->parameter('registry', static fn(Config $config) => new Registry(FileSystem::joinPaths($config->getString('system.authentication.registryPath'), 'accessAttempts.json')))
            ->parameter('limit', static fn(Config $config) => $config->getInt('system.authentication.limits.maxAttempts'))
            ->parameter('resetTime', static fn(Config $config) => $config->getInt('system.authentication.limits.resetTime'))
            ->parameter('rootPath', static fn(App $app) => $app->rootPath());

        $container->define(Authenticator::class);

        $container->onResolved(EventDispatcher::class, $this->addListeners(...));
    }

    public function boot(App $app): void {}

    private function addListeners(EventDispatcher $events, Container $container): void
    {
        $events->on('routeActionResolved', fn(RouteActionResolvedEvent $routeActionResolvedEvent) => $this->checkPermission($routeActionResolvedEvent, $container));
    }

    private function roles(Config $config, Translations $translations): RoleCollection
    {
        $roles = [];

        foreach (new YamlStore($config->getString('system.users.paths.roles'))->all() as $id => $data) {
            $roles[$id] = new Role($id, $data['title'], new Permissions($data['permissions'] ?? []), $translations);
        }

        return new RoleCollection($roles);
    }

    /**
     * Respond with the forbidden error to the actions requiring a permission the logged in user lacks
     */
    private function checkPermission(RouteActionResolvedEvent $routeActionResolvedEvent, Container $container): void
    {
        $attributes = new ReflectionFunction($routeActionResolvedEvent->action())->getAttributes(Permission::class);

        if ($attributes === []) {
            return;
        }

        $user = $container->get(Users::class)->current();

        $permission = Str::interpolate($attributes[0]->newInstance()->name, static fn(string $name): string => $container->get(RouteParams::class)->get($name));

        if ($user === null || !$user->permissions()->has($permission)) {
            $routeActionResolvedEvent->setAction(static fn(): Response => $container->get(ErrorsControllerInterface::class)->error(ResponseStatus::Forbidden));
        }
    }
}
