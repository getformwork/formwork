<?php

namespace Formwork\Fields\Dynamic;

use Formwork\App;
use Formwork\Fields\Exceptions\RecursionException;
use Formwork\Fields\Field;
use Formwork\Interpolator\Interpolator;

/**
 * Computes the value of a field property from an expression
 */
class DynamicFieldValue
{
    /**
     * Whether the dynamic value has been computed
     */
    protected bool $computed = false;

    /**
     * Whether the dynamic value is being computed
     */
    protected bool $computing = false;

    /**
     * Computed value
     */
    protected mixed $value;

    /**
     * @param string $key             Dynamic value key
     * @param string $uncomputedValue Uncomputed value
     * @param Field  $field           Field to which the value belongs
     */
    public function __construct(
        protected readonly string $key,
        protected readonly string $uncomputedValue,
        protected readonly Field $field,
    ) {}

    /**
     * Compute the dynamic field value
     *
     * @throws RecursionException If the value depends on itself
     */
    public function compute(): void
    {
        if ($this->computed) {
            return;
        }

        if ($this->computing) {
            throw new RecursionException(sprintf('Recursion in the computation of dynamic property "%s" of field "%s". Trying to compute "%s"', $this->key, $this->field->name(), $this->uncomputedValue));
        }

        $this->computing = true;

        try {
            $vars = [...App::instance()->getService(DynamicFieldVars::class)->all(), 'this' => $this->field];

            if (($model = $this->field->parentCollection()?->model()) !== null) {
                $vars['model'] = $vars[$model->getModelIdentifier()] = $model;
            }

            $this->value = Interpolator::interpolate($this->uncomputedValue, $vars);

            $this->computed = true;
        } finally {
            $this->computing = false;
        }
    }

    /**
     * Get the key associated to the dynamic value
     */
    public function key(): string
    {
        return $this->key;
    }

    /**
     * Get the computed value
     */
    public function value(): mixed
    {
        if (!$this->computed) {
            $this->compute();
        }

        return $this->value;
    }

    /**
     * Check if the dynamic value has been computed
     */
    public function isComputed(): bool
    {
        return $this->computed;
    }

    /**
     * Get the field to which the dynamic value belongs
     */
    public function field(): Field
    {
        return $this->field;
    }
}
