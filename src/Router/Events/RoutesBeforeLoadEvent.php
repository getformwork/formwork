<?php

namespace Formwork\Router\Events;

use Formwork\Events\Event;
use Formwork\Router\Router;

/**
 * Dispatched before the routes are loaded, so plugins can add or change routes
 *
 * @since 2.3.0
 */
class RoutesBeforeLoadEvent extends Event
{
    public function __construct(Router $router)
    {
        parent::__construct('routesBeforeLoad', ['router' => $router]);
    }

    /**
     * Get the router instance
     */
    public function router(): Router
    {
        return $this->data['router'];
    }
}
