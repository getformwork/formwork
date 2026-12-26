<?php

namespace Formwork\Plugins\Events;

use Formwork\Events\Event;
use Formwork\Plugins\Plugin;

/**
 * Dispatched when a plugin has been enabled
 *
 * @since 2.5.0
 */
class PluginEnabledEvent extends Event
{
    public function __construct(Plugin $plugin)
    {
        parent::__construct('pluginEnabled', ['plugin' => $plugin]);
    }

    /**
     * Get the enabled plugin
     */
    public function plugin(): Plugin
    {
        return $this->data['plugin'];
    }
}
