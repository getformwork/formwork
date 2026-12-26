<?php

namespace Formwork\Fields;

use Formwork\Data\Attributes\Getter;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataMultipleGetter;
use Formwork\Data\Traits\DataMultipleSetter;
use Formwork\Fields\Dynamic\DynamicFieldValue;
use Formwork\Fields\Exceptions\RecursionException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Translations\Translations;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\Str;
use Stringable;
use UnexpectedValueException;

/**
 * Represents a field defined in a scheme, with its value and options
 */
abstract class Field implements Arrayable, Stringable
{
    use DataArrayable;
    use DataMultipleGetter {
        get as protected baseGet;
    }
    use DataMultipleSetter {
        set as protected baseSet;
        remove as protected baseRemove;
    }
    use Translations;

    /**
     * Keys that should not be translated
     *
     * @var list<string>
     */
    protected const array UNTRANSLATABLE_KEYS = ['name', 'type', 'value', 'default', 'translate'];

    /**
     * Field validation status
     */
    protected bool $validated = false;

    /**
     * Whether the field is being validated
     */
    protected bool $validating = false;

    /**
     * @param string               $name                  Field name
     * @param array<string, mixed> $data
     * @param ?FieldCollection     $parentFieldCollection Parent field collection
     *
     * @throws UnexpectedValueException If fields are nested inside other fields
     */
    public function __construct(
        protected string $name,
        array $data = [],
        protected ?FieldCollection $parentFieldCollection = null,
    ) {
        $this->setMultiple(Arr::override($this->defaults(), $data));

        if ($this->has('fields')) {
            throw new UnexpectedValueException('Fields may not have other fields inside');
        }
    }

    public function __toString(): string
    {
        return (string) $this->value();
    }

    /**
     * Get the field name
     */
    #[Getter]
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Get the parent field collection
     */
    public function parent(): ?FieldCollection
    {
        return $this->parentFieldCollection;
    }

    /**
     * Get the field name with the correct syntax to be used in forms
     */
    public function formName(): string
    {
        return $this->get('formName');
    }

    /**
     * Get the field type
     */
    public function type(): string
    {
        return $this->baseGet('type');
    }

    /**
     * Get the name of the view used to display the field, or `null` to use the default one for its type
     *
     * @since 3.0.0
     */
    public function view(): ?string
    {
        return null;
    }

    /**
     * Get the field label
     */
    public function label(): string
    {
        return $this->get('label', $this->name());
    }

    /**
     * Get the field placeholder label
     */
    public function placeholder(): ?string
    {
        return $this->get('placeholder');
    }

    /**
     * Get the field value
     */
    public function value(): mixed
    {
        return $this->get('value', $this->defaultValue());
    }

    /**
     * Get the value returned when the field is read from its model, for example in templates
     *
     * The type of the result depends only on the type of the field. Values read from files may not be valid,
     * so the ones that cannot be converted are treated as empty instead of throwing an exception
     *
     * @since 3.0.0
     */
    public function toValue(): mixed
    {
        return $this->value();
    }

    /**
     * Convert a value of the field to the one used to compare and sort it in queries, which is a scalar, an array or `null`
     *
     * The value is the one written in a file or used in a condition, not the one of the field
     *
     * @internal
     *
     * @since 3.0.0
     */
    public function toComparable(mixed $value): mixed
    {
        return $value;
    }

    /**
     * Get the field default value
     */
    public function defaultValue(): mixed
    {
        return $this->baseGet('default');
    }

    /**
     * Check if the field is empty
     */
    public function isEmpty(): bool
    {
        return Constraint::isEmpty($this->value());
    }

    /**
     * Check if the field is required
     */
    public function isRequired(): bool
    {
        return $this->is('required');
    }

    /**
     * Check if the field is disabled
     */
    public function isDisabled(): bool
    {
        return $this->is('disabled');
    }

    /**
     * Check if the field is visible
     */
    public function isVisible(): bool
    {
        return $this->is('visible');
    }

    /**
     * Check if the field is not visible
     */
    public function isHidden(): bool
    {
        return !$this->isVisible();
    }

    /**
     * Check if the field is read-only
     */
    public function isReadonly(): bool
    {
        return $this->is('readonly');
    }

    /**
     * Check if the field should get the focus when its form or modal is shown
     *
     * @since 2.5.0
     */
    public function hasAutofocus(): bool
    {
        return $this->is('autofocus');
    }

    /**
     * Validate the field value
     *
     * @throws RecursionException  If there is recursion in field validation
     * @throws ValidationException If the field is required but empty
     */
    public function validate(): static
    {
        if ($this->validating) {
            throw new RecursionException(sprintf('Recursion in the validation of field "%s" of type "%s"', $this->name(), $this->type()));
        }

        $this->validating = true;

        $value = $this->value();

        try {
            if ($this->isRequired() && Constraint::isEmpty($value)) {
                throw $this->missingValue();
            }

            $this->set('value', $this->validateValue($value));
        } finally {
            $this->validated = true;

            $this->validating = false;
        }

        return $this;
    }

    /**
     * Check if the field is valid
     */
    public function isValid(): bool
    {
        try {
            $this->validate();
        } catch (ValidationException) {
            return false;
        }
        return true;
    }

    /**
     * Get the validation error message
     *
     * @since 2.3.0
     *
     * @return string|null Error message, or `null` if the field is valid
     */
    public function getValidationError(): ?string
    {
        try {
            $this->validate();
            return null;
        } catch (ValidationException $e) {
            return $this->translation()?->translate('fields.error.' . ($e->getIdentifier() ?? 'invalidValue'), ...array_values($e->getContext() ?? []));
        }
    }

    /**
     * Check if the field has been validated
     */
    public function isValidated(): bool
    {
        return $this->validated;
    }

    /**
     * Check if the value of a key is equal to boolean `true`
     *
     * @param bool $default Value used if the key is not present
     */
    public function is(string $key, bool $default = false): bool
    {
        return $this->get($key, $default) === true;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->baseGet($key, $default);

        if ($value instanceof DynamicFieldValue) {
            if ($key === 'value' && !$value->isComputed()) {
                $this->validated = false;
            }

            $value = $value->value();
        }

        if ($this->isTranslatable($key)) {
            return $this->translate($value);
        }

        return $value;
    }

    public function set(string $key, mixed $value): void
    {
        if (str_ends_with($key, '@')) {
            $key = Str::beforeLast($key, '@');
            $value = new DynamicFieldValue($key, $value, $this);
        }

        if ($key === 'value') {
            // Dynamic values are not known until they are computed
            if (!$value instanceof DynamicFieldValue) {
                $value = $this->normalizeValue($value);
            }
            $this->validated = false;
        }

        $this->baseSet($key, $value);
    }

    public function remove(string $key): void
    {
        if ($key === 'value') {
            $this->validated = false;
        }

        $this->baseRemove($key);
    }

    /**
     * Validate a value and return it as it should be saved
     *
     * The value may be empty, in which case the field is not required
     *
     * @throws ValidationException If the value is not valid
     *
     * @since 3.0.0
     */
    protected function validateValue(mixed $value): mixed
    {
        return $value;
    }

    /**
     * Get the field value as a string, which is empty if it cannot be converted
     *
     * @since 3.0.0
     */
    protected function stringValue(): string
    {
        $value = $this->value();

        return is_scalar($value) || $value instanceof Stringable ? (string) $value : '';
    }

    /**
     * Convert a value when it is set, without validating it
     *
     * @since 3.0.0
     */
    protected function normalizeValue(mixed $value): mixed
    {
        return $value;
    }

    /**
     * Create the exception to throw when a value is not valid
     *
     * @since 3.0.0
     */
    protected function invalidValue(): ValidationException
    {
        return new ValidationException(sprintf('Invalid value for field "%s" of type "%s"', $this->name(), $this->type()));
    }

    /**
     * Create the exception to throw when the field is required but empty
     *
     * @since 3.0.0
     */
    protected function missingValue(): ValidationException
    {
        return new ValidationException(sprintf('Required field "%s" of type "%s" cannot be empty', $this->name(), $this->type()), 'requiredValue');
    }

    /**
     * Check if a field key is translatable
     */
    protected function isTranslatable(string $key): bool
    {
        if (in_array($key, self::UNTRANSLATABLE_KEYS, true)) {
            return false;
        }

        $translatable = $this->baseGet('translate', true);

        if (is_array($translatable)) {
            return in_array($key, $translatable, true);
        }

        return $translatable;
    }

    /**
     * Get the default field data
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'formName' => Str::dotNotationToBrackets($this->name()),
            'required' => false,
            'disabled' => false,
            'visible'  => true,
            'readonly' => false,
        ];
    }
}
