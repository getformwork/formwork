<?php

namespace Formwork\Panel\Events;

use Formwork\Events\Event;

/**
 * @since 2.5.0
 */
class PanelOptionsSavedEvent extends Event
{
    /**
     * @param 'site'|'system'      $type
     * @param array<string, mixed> $options
     */
    public function __construct(string $type, array $options)
    {
        parent::__construct('panelOptionsSaved', ['type' => $type, 'options' => $options]);
    }

    /**
     * Get the type of the options, `system` or `site`
     *
     * @return 'site'|'system'
     */
    public function type(): string
    {
        return $this->data['type'];
    }

    /**
     * Get the saved options, which override the defaults
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->data['options'];
    }
}
