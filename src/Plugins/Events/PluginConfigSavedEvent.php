<?php

namespace Formwork\Plugins\Events;

use Formwork\Events\Event;
use Formwork\Plugins\Plugin;

/**
 * Dispatched when the options of a plugin have been saved
 *
 * @since 2.5.0
 */
class PluginConfigSavedEvent extends Event
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(Plugin $plugin, array $config)
    {
        parent::__construct('pluginConfigSaved', ['plugin' => $plugin, 'config' => $config]);
    }

    /**
     * Get the plugin whose options were saved
     */
    public function plugin(): Plugin
    {
        return $this->data['plugin'];
    }

    /**
     * Get the saved config, which overrides the defaults of the plugin manifest
     *
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->data['config'];
    }
}
