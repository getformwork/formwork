<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Site;
use Formwork\Templates\Template;
use Formwork\Utils\Constraint;

/**
 * @since 3.0.0
 */
class TemplateField extends Field
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        protected Site $site,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
    }

    public function toValue(): ?Template
    {
        $value = $this->value();

        // Dynamic default values can already be templates
        return $value instanceof Template ? $value : $this->site->templates()->get($this->stringValue());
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

        if (!is_string($value) || !$this->site->templates()->has($value)) {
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
