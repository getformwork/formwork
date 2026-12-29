<?php

namespace Formwork\Router\Events;

use Formwork\Events\Event;
use Formwork\Router\Router;

/**
 * Dispatched after the routes have been loaded
 *
 * @since 2.3.0
 */
class RoutesAfterLoadEvent extends Event
{
    public function __construct(Router $router)
    {
        parent::__construct('routesAfterLoad', ['router' => $router]);
    }

    /**
     * Get the router instance
     */
    public function router(): Router
    {
        return $this->data['router'];
    }
}
