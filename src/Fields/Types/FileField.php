<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Field;
use Formwork\Fields\Types\Traits\ModelFiles;
use Formwork\Files\File;
use Formwork\Utils\Constraint;

/**
 * @since 3.0.0
 */
class FileField extends Field
{
    use ModelFiles;

    public function return(): ?File
    {
        return $this->value() !== null
            ? $this->getFiles()->get($this->value())
            : null;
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
