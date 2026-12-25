<?php

namespace Formwork\Router\Events;

use Formwork\Events\Event;
use Formwork\Router\Router;

/**
 * Dispatched to load the routes which go before the public ones
 *
 * @since 3.0.0
 */
class RoutesLoadEvent extends Event
{
    public function __construct(Router $router)
    {
        parent::__construct('routesLoad', ['router' => $router]);
    }

    /**
     * Get the router instance
     */
    public function router(): Router
    {
        return $this->data['router'];
    }
}
