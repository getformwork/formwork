<?php

namespace Formwork\Services;

use Formwork\App;

/**
 * Interface for the providers of services
 *
 * @since 3.0.0
 */
interface ServiceProviderInterface
{
    /**
     * Define services in the container
     *
     * Services must not be resolved here, as they may be not all defined yet
     */
    public function register(Container $container): void;

    /**
     * Run after the services of all the providers have been defined
     */
    public function boot(App $app): void;
}
