<?php

namespace Formwork\Services\Providers;

use Formwork\Backup\Backupper;
use Formwork\Cms\App;
use Formwork\Commands\BackupCommand;
use Formwork\Config\Config;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;

/**
 * @since 3.0.0
 */
final class BackupServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(Backupper::class)
            ->parameter('options', static fn(Config $config) => $config->getArray('system.backup'))
            ->parameter('rootPath', static fn(App $app) => $app->rootPath());
    }

    public function boot(App $app): void
    {
        $app->commands()->add('backup', BackupCommand::class, 'Create a backup of the Formwork installation');
    }
}
