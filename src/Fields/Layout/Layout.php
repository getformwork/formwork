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
    protected LayoutItemCollection $sections;

    /**
     * Layout tabs collection
     */
    protected LayoutItemCollection $tabs;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(protected readonly array $data, protected Translations $translations) {}

    /**
     * Get the layout sections
     */
    public function sections(): LayoutItemCollection
    {
        return $this->sections ??= new LayoutItemCollection($this->data['sections'] ?? [], $this->translations)
            ->sortBy('order');
    }

    /**
     * Check if a field is in one of the sections
     *
     * @since 3.0.0
     */
    public function hasField(string $name): bool
    {
        return $this->sections()->some(static fn(LayoutItem $layoutItem): bool => in_array($name, $layoutItem->get('fields', []), true));
    }

    /**
     * Get the layout tabs
     *
     * @since 2.2.0
     */
    public function tabs(): LayoutItemCollection
    {
        return $this->tabs ??= new LayoutItemCollection($this->data['tabs'] ?? [], $this->translations)
            ->sortBy('order');
    }
}
