<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Site;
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
        protected Site $site,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
    }

    /**
     * Return whether the field should allow selecting the Site, which corresponds to an empty value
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
        return $this->get('collection') ?? $this->site->descendants();
    }

    public function toValue(): Page|Site|null
    {
        $value = $this->value();

        // Dynamic default values can already be pages
        if ($value instanceof Page || $value instanceof Site) {
            return $value;
        }

        if (Constraint::isEmpty($value)) {
            return $this->allowSite() ? $this->site : null;
        }

        return is_scalar($value) ? $this->site->findPage((string) $value) : null;
    }

    protected function normalizeValue(mixed $value): mixed
    {
        if ($value === $this->site) {
            return '';
        }

        if ($value instanceof Page) {
            return $value->route();
        }

        return $value;
    }

    protected function validateValue(mixed $value): ?string
    {
        if ($value !== null && !is_scalar($value)) {
            throw $this->invalidValue();
        }

        $value = $value !== null ? (string) $value : null;

        if ($this->allowSite()) {
            // An empty value is the Site, so a missing one must not be confused with it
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
