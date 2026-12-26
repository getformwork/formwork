<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Templates\Template;
use Formwork\Templates\Templates;
use Formwork\Utils\Constraint;

/**
 * Handles the selection of the template of a page
 *
 * @since 3.0.0
 */
class TemplateField extends Field
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        protected Templates $templates,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
    }

    public function toValue(): ?Template
    {
        $value = $this->value();

        // Dynamic default values can already be templates
        return $value instanceof Template ? $value : $this->templates->get($this->stringValue());
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof Template ? $value->name() : $value;
    }

    protected function validateValue(mixed $value): ?string
    {
        if (Constraint::isEmpty($value)) {
            return null;
        }

        if (!is_string($value) || !$this->templates->has($value)) {
            throw $this->invalidValue();
        }

        return $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion'],
        ];
    }
}
