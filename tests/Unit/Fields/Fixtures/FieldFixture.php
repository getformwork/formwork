<?php

namespace Formwork\Tests\Unit\Fields\Fixtures;

use Closure;
use Formwork\Fields\Field;

/**
 * Field without any behavior of its own, unless given with closures
 */
final class FieldFixture extends Field
{
    /**
     * @var (Closure(self, mixed): mixed)|null
     */
    public ?Closure $validateValue = null;

    /**
     * @var (Closure(self, mixed): mixed)|null
     */
    public ?Closure $normalizeValue = null;

    /**
     * @var (Closure(self): mixed)|null
     */
    public ?Closure $toValue = null;

    public function toValue(): mixed
    {
        return $this->toValue !== null ? ($this->toValue)($this) : parent::toValue();
    }

    protected function validateValue(mixed $value): mixed
    {
        return $this->validateValue !== null ? ($this->validateValue)($this, $value) : $value;
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $this->normalizeValue !== null ? ($this->normalizeValue)($this, $value) : $value;
    }
}
