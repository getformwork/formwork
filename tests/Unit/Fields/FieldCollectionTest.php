<?php

namespace Formwork\Tests\Unit\Fields;

use Formwork\Content\Model;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\Layout\Layout;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Fields\Fixtures\FieldFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;

#[CoversClass(FieldCollection::class)]
final class FieldCollectionTest extends TestCase
{
    public function testSetLayoutAndGetLayout(): void
    {
        $fieldCollection = new FieldCollection();
        $layout = $this->createStub(Layout::class);

        $fieldCollection->setLayout($layout);

        $this->assertSame($layout, $fieldCollection->layout());
    }

    public function testSetModelAndGetModel(): void
    {
        $fieldCollection = new FieldCollection();
        $model = $this->createStub(Model::class);

        $fieldCollection->setModel($model);

        $this->assertSame($model, $fieldCollection->model());
    }

    public function testModelIsNullByDefault(): void
    {
        $fieldCollection = new FieldCollection();

        $this->assertNull($fieldCollection->model());
    }

    public function testValuesOfLazyCollectionsAreSetWhenTheFieldsAreLoaded(): void
    {
        $fieldCollection = FieldCollection::createLazy(fn(): array => [
            'name'  => $this->createField('name', ['type' => 'text', 'value' => 'Test User']),
            'email' => $this->createField('email', ['type' => 'email', 'value' => 'user@example.test']),
        ]);

        $fieldCollection->setValues(['name' => 'First', 'email' => 'first@example.test'])->setValues(['name' => 'Second']);
        $this->assertTrue(new ReflectionClass(FieldCollection::class)->isUninitializedLazyObject($fieldCollection));

        $this->assertSame('Second', $fieldCollection->get('name')?->value());
        $this->assertSame('first@example.test', $fieldCollection->get('email')?->value());

        $fieldCollection->setValues(['name' => 'Third']);
        $this->assertSame('Third', $fieldCollection->get('name')->value());
    }

    public function testExtractReturnsFieldValuesWithKeys(): void
    {
        $fieldCollection = new FieldCollection([
            'name' => $this->createField('name', [
                'type'  => 'text',
                'value' => 'Test User',
            ]),
            'email' => $this->createField('email', [
                'type'  => 'email',
                'value' => 'user@example.test',
            ]),
        ]);

        $this->assertSame(
            [
                'name'  => 'Test User',
                'email' => 'user@example.test',
            ],
            $this->values($fieldCollection),
        );
    }

    public function testExtractUsesDefaultForMissingKeys(): void
    {
        $fieldCollection = new FieldCollection([
            'name'  => $this->createField('name', ['type' => 'text']),
            'email' => $this->createField('email', ['type' => 'email']),
        ]);

        $this->assertSame(
            [
                'name'  => 'fallback',
                'email' => 'fallback',
            ],
            $this->values($fieldCollection, 'missing', 'fallback'),
        );
    }

    public function testSetValuesReturnsSameCollection(): void
    {
        $fieldCollection = new FieldCollection([
            'name' => $this->createField('name', ['type' => 'text']),
        ]);

        $this->assertSame($fieldCollection, $fieldCollection->setValues(['name' => 'Test User']));
    }

    public function testSetValuesSetsValuesForFieldsPresentInData(): void
    {
        $fieldCollection = new FieldCollection([
            'name'  => $this->createField('name', ['type' => 'text']),
            'email' => $this->createField('email', ['type' => 'email']),
        ]);

        $fieldCollection->setValues([
            'name'  => 'Test User',
            'email' => 'user@example.test',
        ]);

        $this->assertSame(
            [
                'name'  => 'Test User',
                'email' => 'user@example.test',
            ],
            $this->values($fieldCollection),
        );
    }

    public function testSetValuesDoesNotChangeFieldsMissingFromData(): void
    {
        $fieldCollection = new FieldCollection([
            'name' => $this->createField('name', [
                'type'  => 'text',
                'value' => 'Existing name',
            ]),
            'email' => $this->createField('email', [
                'type'  => 'email',
                'value' => 'existing@example.test',
            ]),
        ]);

        $fieldCollection->setValues(['name' => 'Test User']);

        $this->assertSame(
            [
                'name'  => 'Test User',
                'email' => 'existing@example.test',
            ],
            $this->values($fieldCollection),
        );
    }

    #[TestWith(['enabled', false], "'enabled' => false")]
    #[TestWith(['nullable', null], "'nullable' => null")]
    #[TestWith(['empty', ''], "'empty' => ''")]
    public function testSetValuesPreservesValuesThatArePresent(string $name, mixed $value): void
    {
        $fieldCollection = new FieldCollection([
            $name => $this->createField($name, [
                'type'  => 'text',
                'value' => 'original',
            ]),
        ]);

        $fieldCollection->setValues([$name => $value]);

        $this->assertSame([$name => $value], $this->values($fieldCollection));
    }

    public function testValidateReturnsSameCollection(): void
    {
        $fieldCollection = new FieldCollection([
            'name' => $this->createField('name', [
                'type'  => 'text',
                'value' => 'Test User',
            ]),
        ]);

        $this->assertSame($fieldCollection, $fieldCollection->validate());

        $this->assertTrue($fieldCollection->isValidated());
    }

    public function testValidateValidatesAllFields(): void
    {
        $validated = [];

        $first = $this->createField('first', [
            'type'  => 'text',
            'value' => 'first',
        ]);

        $first->validateValue = function (FieldFixture $field, mixed $value) use (&$validated): mixed {
            $validated[] = $field->name();
            return $value;
        };

        $second = $this->createField('second', [
            'type'  => 'text',
            'value' => 'second',
        ]);

        $second->validateValue = function (FieldFixture $field, mixed $value) use (&$validated): mixed {
            $validated[] = $field->name();

            return $value;
        };

        $fieldCollection = new FieldCollection([
            'first'  => $first,
            'second' => $second,
        ]);

        $fieldCollection->validate();

        $this->assertSame(['first', 'second'], $validated);
        $this->assertTrue($fieldCollection->isValidated());
    }

    public function testIsValidReturnsTrueWhenAllFieldsAreValid(): void
    {
        $fieldCollection = new FieldCollection([
            'name' => $this->createField('name', [
                'type'  => 'text',
                'value' => 'Test User',
            ]),
            'email' => $this->createField('email', [
                'type'  => 'text',
                'value' => 'user@example.test',
            ]),
        ]);

        $this->assertTrue($fieldCollection->isValid());
        $this->assertTrue($fieldCollection->isValidated());
    }

    public function testIsValidReturnsFalseWhenOneFieldIsInvalid(): void
    {
        $field = $this->createField('invalid', [
            'type'  => 'text',
            'value' => '',
        ]);

        $field->validateValue = static function (): never {
            throw new ValidationException('Invalid value');
        };

        $valid = $this->createField('valid', [
            'type'  => 'text',
            'value' => 'valid',
        ]);

        $fieldCollection = new FieldCollection([
            'invalid' => $field,
            'valid'   => $valid,
        ]);

        $this->assertFalse($fieldCollection->isValid());
        $this->assertTrue($field->isValidated());
        $this->assertTrue($valid->isValidated());
    }

    public function testIsValidValidatesEveryFieldEvenAfterAnInvalidField(): void
    {
        $validated = [];

        $invalid = $this->createField('invalid', [
            'type'  => 'text',
            'value' => '',
        ]);

        $invalid->validateValue = function (FieldFixture $field, mixed $value) use (&$validated): never {
            $validated[] = $field->name();

            throw new ValidationException('Invalid value');
        };

        $valid = $this->createField('valid', [
            'type'  => 'text',
            'value' => 'valid',
        ]);

        $valid->validateValue = function (FieldFixture $field, mixed $value) use (&$validated): mixed {
            $validated[] = $field->name();

            return $value;
        };

        $fieldCollection = new FieldCollection([
            'invalid' => $invalid,
            'valid'   => $valid,
        ]);

        $this->assertFalse($fieldCollection->isValid());
        $this->assertSame(['invalid', 'valid'], $validated);
    }

    public function testIsValidatedReturnsFalseUntilAllFieldsHaveBeenValidated(): void
    {
        $fieldCollection = new FieldCollection([
            'first' => $this->createField('first', [
                'type'  => 'text',
                'value' => 'first',
            ]),
            'second' => $this->createField('second', [
                'type'  => 'text',
                'value' => 'second',
            ]),
        ]);

        $this->assertFalse($fieldCollection->isValidated());

        $fieldCollection->first()?->validate();

        $this->assertFalse($fieldCollection->isValidated());

        $fieldCollection->last()?->validate();

        $this->assertTrue($fieldCollection->isValidated());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createField(string $name, array $data): FieldFixture
    {
        return new FieldFixture($name, $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function values(FieldCollection $fieldCollection, string $key = 'value', mixed $default = null): array
    {
        /** @var array<string, mixed> $values */
        $values = $fieldCollection->extract($key, $default);

        return $values;
    }
}
