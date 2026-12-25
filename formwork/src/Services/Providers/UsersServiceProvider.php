<?php

namespace Formwork\Services\Providers;

use Formwork\Authentication\Authenticator;
use Formwork\Authentication\RateLimiter;
use Formwork\Cms\App;
use Formwork\Config\Config;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Log\Registry;
use Formwork\Parsers\Yaml;
use Formwork\Router\Events\RouteActionResolvedEvent;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Translations\Translations;
use Formwork\Users\Attributes\Permission;
use Formwork\Users\Permissions;
use Formwork\Users\Role;
use Formwork\Users\RoleCollection;
use Formwork\Users\UserFactory;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use ReflectionFunction;

/**
 * @since 3.0.0
 */
final class UsersServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(UserFactory::class);

        // Users need the service they belong to, so they are loaded only after it is resolved
        $container->define(Users::class, static fn() => new Users([], new RoleCollection()))
            ->onResolved($this->loadRoles(...))
            ->onResolved($this->loadUsers(...));

        $container->define(RateLimiter::class)
            ->parameter('registry', static fn(Config $config) => new Registry(FileSystem::joinPaths($config->getString('system.authentication.registryPath'), 'accessAttempts.json')))
            ->parameter('limit', static fn(Config $config) => $config->getInt('system.authentication.limits.maxAttempts'))
            ->parameter('resetTime', static fn(Config $config) => $config->getInt('system.authentication.limits.resetTime'))
            ->parameter('rootPath', static fn(App $app) => $app->rootPath());

        $container->define(Authenticator::class);

        $container->onResolved(EventDispatcher::class, $this->addListeners(...));
    }

    public function boot(App $app): void {}

    private function addListeners(EventDispatcher $eventDispatcher, Container $container): void
    {
        $eventDispatcher->on('routeActionResolved', fn(RouteActionResolvedEvent $routeActionResolvedEvent) => $this->checkPermission($routeActionResolvedEvent, $container));
    }

    private function loadRoles(Users $users, Config $config, Translations $translations): void
    {
        foreach (FileSystem::listFiles($path = $config->getString('system.users.paths.roles')) as $file) {
            if (FileSystem::extension($file) !== 'yaml') {
                continue;
            }
            /**
             * @var array{title: string, permissions?: array<string, bool>}
             */
            $data = Yaml::parseFile(FileSystem::joinPaths($path, $file));
            $id = FileSystem::name($file);
            $permissions = new Permissions($data['permissions'] ?? []);
            $users->roles()->set($id, new Role($id, $data['title'], $permissions, $translations));
        }
    }

    private function loadUsers(Users $users, Config $config, UserFactory $userFactory): void
    {
        foreach (FileSystem::listFiles($path = $config->getString('system.users.paths.accounts')) as $file) {
            if (FileSystem::extension($file) !== 'yaml') {
                continue;
            }
            /**
             * @var array{username: string, fullname: string, hash: string, email: string, language: string, role?: string, image?: string, colorScheme?: string}
             */
            $data = Yaml::parseFile(FileSystem::joinPaths($path, $file));
            $users->set($data['username'], $userFactory->make($data));
        }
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

        $user = $container->get(Users::class)->loggedIn();

        if ($user === null || !$user->permissions()->has($attributes[0]->newInstance()->name)) {
            $routeActionResolvedEvent->setAction(static fn(): Response => $container->get(ErrorsControllerInterface::class)->error(ResponseStatus::Forbidden));
        }
    }
}
