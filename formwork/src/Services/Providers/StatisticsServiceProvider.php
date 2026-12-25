<?php

namespace Formwork\Services\Providers;

use Formwork\Cms\App;
use Formwork\Config\Config;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Statistics\Statistics;
use Formwork\Translations\Translations;

/**
 * @since 3.0.0
 */
final class StatisticsServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(Statistics::class)
            ->parameter('options', static fn(Config $config) => $config->getArray('site.statistics'))
            ->parameter('translation', static fn(Translations $translations) => $translations->getCurrent());
    }

    public function boot(App $app): void {}
}
