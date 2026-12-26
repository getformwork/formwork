<?php

namespace Formwork\Fields\Layout;

use Formwork\Translations\Translations;

/**
 * Describes how the fields of a scheme are organized in tabs and sections
 */
class Layout
{
    /**
     * Layout sections collection
     */
    protected SectionCollection $sections;

    /**
     * Layout tabs collection
     */
    protected TabCollection $tabs;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(protected array $data, protected Translations $translations) {}

    /**
     * Get the layout sections
     */
    public function sections(): SectionCollection
    {
        return $this->sections ??= new SectionCollection($this->data['sections'] ?? [], $this->translations)
            ->sortBy('order');
    }

    /**
     * Get the layout tabs
     *
     * @since 2.2.0
     */
    public function tabs(): TabCollection
    {
        return $this->tabs ??= new TabCollection($this->data['tabs'] ?? [], $this->translations)
            ->sortBy('order');
    }
}
