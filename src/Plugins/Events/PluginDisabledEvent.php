<?php

namespace Formwork\Plugins\Events;

use Formwork\Events\Event;
use Formwork\Plugins\Plugin;

/**
 * Dispatched when a plugin has been disabled
 *
 * @since 2.5.0
 */
class PluginDisabledEvent extends Event
{
    public function __construct(Plugin $plugin)
    {
        parent::__construct('pluginDisabled', ['plugin' => $plugin]);
    }

    /**
     * Get the disabled plugin
     */
    public function plugin(): Plugin
    {
        return $this->data['plugin'];
    }
}
