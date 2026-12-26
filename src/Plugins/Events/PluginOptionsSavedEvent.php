<?php

namespace Formwork\Plugins\Events;

use Formwork\Events\Event;
use Formwork\Plugins\Plugin;

/**
 * Dispatched when the options of a plugin have been saved
 *
 * @since 2.5.0
 */
class PluginOptionsSavedEvent extends Event
{
    /**
     * @param array<string, mixed> $options
     */
    public function __construct(Plugin $plugin, array $options)
    {
        parent::__construct('pluginOptionsSaved', ['plugin' => $plugin, 'options' => $options]);
    }

    /**
     * Get the plugin whose options were saved
     */
    public function plugin(): Plugin
    {
        return $this->data['plugin'];
    }

    /**
     * Get the saved options, which override the defaults of the plugin manifest
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->data['options'];
    }
}
