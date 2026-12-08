<?php

namespace Formwork\Panel\Events;

use Formwork\Events\Event;
use Formwork\Panel\Actions\ActionItemCollection;
use Formwork\Translations\Translation;

/**
 * Dispatched once per request for each group of actions, like `pages.editor.header`, the first time it is shown
 *
 * Listeners can add, remove and move the actions, also inside dropdowns and button groups.
 *
 * @since 2.5.0
 */
class PanelActionsLoadedEvent extends Event
{
    public function __construct(string $group, ActionItemCollection $actionItemCollection, Translation $translation)
    {
        parent::__construct('panelActionsLoaded', ['group' => $group, 'actions' => $actionItemCollection, 'translation' => $translation]);
    }

    /**
     * Get the name of the group of actions, like `pages.editor.header`
     */
    public function group(): string
    {
        return $this->data['group'];
    }

    /**
     * Get the actions of the group, in the order they are shown
     */
    public function actions(): ActionItemCollection
    {
        return $this->data['actions'];
    }

    /**
     * Get the translations instance
     */
    public function translation(): Translation
    {
        return $this->data['translation'];
    }
}
