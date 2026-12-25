<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Pages\PageContentType;
use Formwork\Utils\Constraint;

/**
 * @since 3.0.0
 */
class PageField extends Field
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        protected PageContentType $pages,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
    }

    /**
     * Return whether the field should allow selecting the site instead of a page, which corresponds to an empty value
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
     * Return the page, or `null` if there is none or the site is selected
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
            throw $this->invalidValue();
        }

        $value = $value !== null ? (string) $value : null;

        if ($this->allowSite()) {
            // An empty value is the site, so a missing one must not be confused with it
            return $value ?? throw new ValidationException(sprintf('Missing value for field "%s" of type "%s"', $this->name(), $this->type()), 'requiredValue');
        }

        return Constraint::isEmpty($value) ? null : $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion'],
        ];
    }
}
