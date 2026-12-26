<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Pages\Page;
use Formwork\Pages\Pages;

/**
 * Handles a URL-friendly identifier, optionally generated from another field
 *
 * @since 3.0.0
 */
class SlugField extends TextField
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        protected Pages $pages,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
    }

    /**
     * Get the source field from which this field derives its value
     *
     * @return Field|null Source field, or `null` if it is not set
     */
    public function source(): ?Field
    {
        if (($source = $this->get('source')) === null) {
            return null;
        }

        return $this->parent()?->get($source);
    }

    /**
     * Check if the field is set to auto-update its value
     */
    public function autoUpdate(): bool
    {
        return $this->is('autoUpdate', true);
    }

    /**
     * Check if the field has a unique value among the slugs of the sibling pages
     *
     * @throws ValidationException If the field containing the parent page is missing or is not valid
     */
    public function hasUniqueValue(): bool
    {
        $root = $this->get('root');

        if ($root === null) {
            $model = $this->parent()?->model();

            if ($model instanceof Page) {
                return !$model->siblings()->everyItem()->slug()->contains($this->value());
            }

            return true;
        }

        $parentField = $this->parent()?->get($root);
        $parent = $parentField instanceof PageField ? $parentField->toValue() : null;

        // Without a parent page the slug must be unique in the first level, but only if the field allows it
        if ($parent === null && !($parentField instanceof PageField && $parentField->allowSite() && $parentField->isEmpty())) {
            throw new ValidationException(sprintf('Invalid parent reference for field "%s" of type "%s"', $this->name(), $this->type()));
        }

        foreach (($parent ?? $this->pages)->children() as $child) {
            if ($child->slug() === $this->value()) {
                return false;
            }
        }

        return true;
    }

    protected function validateValue(mixed $value): string
    {
        $value = parent::validateValue($value);

        if ($value === '') {
            return '';
        }

        if ($this->has('min') && mb_strlen($value) < $this->get('min')) {
            throw new ValidationException(sprintf('The minimum allowed length for field "%s" of type "%s" is %d', $this->name(), $this->type(), $this->get('min')), 'valueTooShort', ['min' => $this->get('min')]);
        }

        if ($this->has('max') && mb_strlen($value) > $this->get('max')) {
            throw new ValidationException(sprintf('The maximum allowed length for field "%s" of type "%s" is %d', $this->name(), $this->type(), $this->get('max')), 'valueTooLong', ['max' => $this->get('max')]);
        }

        if (!$this->hasUniqueValue()) {
            throw new ValidationException(sprintf('The value of field "%s" of type "%s" must be unique', $this->name(), $this->type()), 'valueAlreadyExists');
        }

        return $value;
    }
}
