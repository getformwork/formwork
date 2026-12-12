<?php

namespace Formwork\Panel\Events;

use Formwork\Events\Event;
use Formwork\Panel\Sections\PanelSectionCollection;
use Formwork\Translations\Translation;

/**
 * Dispatched once per request for each group of sections, like `users.profile`, the first time it is shown
 *
 * Listeners can add, remove and move the sections.
 *
 * @since 2.5.0
 */
class PanelSectionsLoadedEvent extends Event
{
    public function __construct(string $group, PanelSectionCollection $panelSectionCollection, Translation $translation)
    {
        parent::__construct('panelSectionsLoaded', ['group' => $group, 'sections' => $panelSectionCollection, 'translation' => $translation]);
    }

    /**
     * Get the name of the group of sections, like `users.profile`
     */
    public function group(): string
    {
        return $this->data['group'];
    }

    /**
     * Get the sections of the group, in the order they are shown
     */
    public function sections(): PanelSectionCollection
    {
        return $this->data['sections'];
    }

    /**
     * Get the translations instance
     */
    public function translation(): Translation
    {
        return $this->data['translation'];
    }
}
