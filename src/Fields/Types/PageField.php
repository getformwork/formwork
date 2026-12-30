<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Pages\Pages;
use Formwork\Templates\Templates;
use Formwork\Utils\Constraint;

/**
 * Handles the selection of a page, saved as its route
 *
 * @since 3.0.0
 */
class PageField extends Field
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentCollection,
        protected readonly Pages $pages,
        protected readonly Templates $templates,
    ) {
        parent::__construct($name, $data, $parentCollection);
    }

    public function __toString(): string
    {
        return (string) $this->toValue()?->title();
    }

    /**
     * Check if the field allows selecting the site
     */
    public function allowSite(): bool
    {
        return $this->is('allowSite');
    }

    /**
     * Get the collection of pages associated with the field
     */
    public function collection(): PageCollection
    {
        return $this->get('collection') ?? $this->pages->all();
    }

    /**
     * Get the pages which can be selected, by route
     *
     * @return array<string, array{title: string, level: int, icon: string, childrenTemplates: list<string>|null}>
     */
    public function options(): array
    {
        $options = [];

        if ($this->get('collection') !== null) {
            foreach ($this->collection() as $page) {
                $options[$page->route() ?? ''] = [
                    'title'             => (string) $page->title(),
                    'level'             => $page->level(),
                    'icon'              => $page->icon(),
                    'childrenTemplates' => $page->scheme()->options()->get('children.templates'),
                ];
            }

            return $options;
        }

        foreach ($this->pages->query()->select('route', 'title', 'icon', 'template') as ['route' => $route, 'title' => $title, 'icon' => $icon, 'template' => $template]) {
            $schemeOptions = $this->templates->get($template)?->scheme()->options();

            $options[$route] = [
                'title'             => (string) $title,
                'level'             => substr_count($route, '/') - 1,
                'icon'              => $icon ?? $schemeOptions?->get('icon') ?? 'page',
                'childrenTemplates' => $schemeOptions?->get('children.templates'),
            ];
        }

        return $options;
    }

    /**
     * Get the page, or `null` if there is none or the site is selected
     */
    public function toValue(): ?Page
    {
        $value = $this->value();

        // Dynamic default values can already be pages
        if ($value instanceof Page) {
            return $value;
        }

        return is_scalar($value) && !Constraint::isEmpty($value) ? $this->pages->find((string) $value) : null;
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof Page ? $value->route() : $value;
    }

    protected function validateValue(mixed $value): ?string
    {
        if ($value !== null && !is_scalar($value)) {
            throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s"', $this->name(), $this->type()));
        }

        $value = $value !== null ? (string) $value : null;

        if ($this->allowSite()) {
            // An empty value is the site, so a missing one must not be confused with it
            return $value ?? throw new ValidationException(sprintf('Missing value for field "%s" of type "%s"', $this->name(), $this->type()), 'requiredValue');
        }

        return Constraint::isEmpty($value) ? null : $value;
    }
}
