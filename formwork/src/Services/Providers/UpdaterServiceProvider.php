<?php

namespace Formwork\Services\Providers;

use Formwork\Cms\App;
use Formwork\Commands\UpdatesCommand;
use Formwork\Config\Config;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Updater\Updater;

/**
 * @since 3.0.0
 */
final class UpdaterServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(Updater::class)
            ->parameter('options', static fn(Config $config) => $config->getArray('system.updates'))
            ->parameter('rootPath', static fn(App $app) => $app->rootPath());
    }

    public function boot(App $app): void
    {
        $app->commands()->add('updates', UpdatesCommand::class, 'Manage Formwork updates');
    }
}
