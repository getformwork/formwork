<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Field;
use Formwork\Fields\Types\Traits\ModelFiles;
use Formwork\Files\File;
use Formwork\Utils\Constraint;

/**
 * Handles the selection of a file of the model
 *
 * @since 3.0.0
 */
class FileField extends Field
{
    use ModelFiles;

    public function toValue(): ?File
    {
        $name = $this->stringValue();

        return $name !== '' ? $this->getFiles()->get($name) : null;
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof File ? $value->name() : $value;
    }

    protected function validateValue(mixed $value): ?string
    {
        if (Constraint::isEmpty($value)) {
            return null;
        }

        if (!is_string($value)) {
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
