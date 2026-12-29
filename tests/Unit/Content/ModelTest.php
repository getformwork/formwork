<?php

namespace Formwork\Tests\Unit\Content;

use BadMethodCallException;
use DateTimeImmutable;
use Formwork\App;
use Formwork\Content\Model;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Schemes\Scheme;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Content\Fixtures\ModelFixture;
use Formwork\Tests\Unit\Content\Fixtures\UninitializedModelFixture;
use Formwork\Tests\Unit\Fields\Fixtures\FieldFixture;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Model::class)]
#[CoversClass(Field::class)]
final class ModelTest extends TestCase
{
    public function testModelIdentifierIsTheOneOfTheClass(): void
    {
        $this->assertSame('fixture', $this->model()->getModelIdentifier());
    }

    public function testSchemeIsReturned(): void
    {
        $scheme = $this->scheme();

        $this->assertSame($scheme, new ModelFixture([], $scheme)->scheme());
    }

    public function testFieldsHaveTheCurrentData(): void
    {
        $modelFixture = $this->validatingModel(['title' => 'Title']);
        $fields = $modelFixture->fields();
        $this->assertSame('Title', $fields->get('title')?->value());

        $modelFixture->set('title', 'Changed');
        $this->assertSame('Changed', $modelFixture->fields()->get('title')?->value());

        // The fields do not change the model
        $fields->get('title')->set('value', 'Other');
        $this->assertSame('Changed', $modelFixture->get('title'));
    }

    public function testReadingAValueCreatesOnlyItsField(): void
    {
        $scheme = $this->createMock(Scheme::class);
        $scheme->method('hasField')->willReturnCallback(static fn(string $name): bool => $name === 'title');
        $scheme->expects($this->exactly(3))->method('field')->willReturnCallback(static fn(string $name): ?Field => $name === 'title' ? new FieldFixture('title', ['type' => 'text']) : null);
        $scheme->expects($this->never())->method('fields');

        $modelFixture = new ModelFixture(['title' => 'Hello', 'extra' => 'x'], $scheme);

        $this->assertTrue($modelFixture->has('title'));
        $this->assertSame('Hello', $modelFixture->get('title'));
        $this->assertSame('Hello', $modelFixture->get('title'));
        $this->assertSame('x', $modelFixture->get('extra'));
    }

    public function testFieldsKnowTheirModelAndReceiveTheData(): void
    {
        $model = $this->model(['title' => 'Hello']);

        $this->assertSame($model, $model->fields()->model());
        $this->assertSame('Hello', $model->fields()->get('title')?->value());
    }

    public function testDataIsReturned(): void
    {
        $this->assertSame(['title' => 'Hello'], $this->model(['title' => 'Hello'])->data());
    }

    public function testAppReturnsTheApplicationInstance(): void
    {
        $this->assertSame(App::instance(), $this->model()->get('app'));
    }

    // has()

    public function testHasReportsAttributedGettersEvenWhenTheyReturnNothing(): void
    {
        $model = $this->model();

        $this->assertTrue($model->has('summary'));
        $this->assertTrue($model->has('alias'));
    }

    public function testHasReportsFields(): void
    {
        $this->assertTrue($this->model()->has('title'));
    }

    public function testHasReportsDataKeysIncludingNestedOnes(): void
    {
        $model = $this->model(['extra' => ['nested' => ['value' => 1]]]);

        $this->assertTrue($model->has('extra'));
        $this->assertTrue($model->has('extra.nested.value'));
        $this->assertFalse($model->has('extra.nested.missing'));
    }

    public function testHasIsFalseForUnknownKeys(): void
    {
        $this->assertFalse($this->model()->has('nothing'));
    }

    public function testHasIgnoresPropertiesAndMethodsWithoutAttributes(): void
    {
        $this->assertFalse($this->model()->has('internal'));
    }

    // get()

    public function testGetUsesMethodGetters(): void
    {
        $this->assertSame('Summary of Hello', $this->model(['title' => 'Hello'])->get('summary'));
    }

    public function testGetUsesPropertyGettersAndCustomKeys(): void
    {
        $model = $this->model();

        $this->assertSame('initial-slug', $model->get('slug'));
        $this->assertSame('secret-alias', $model->get('alias'));
    }

    public function testGetterKeyIsDerivedFromTheMethodName(): void
    {
        $this->assertSame('default-mode', $this->model()->get('mode'));
    }

    public function testUninitializedPropertyGetterReturnsTheDefault(): void
    {
        $uninitializedModelFixture = new UninitializedModelFixture([], $this->scheme());

        $this->assertTrue($uninitializedModelFixture->has('uninitialized'));
        $this->assertSame('fallback', $uninitializedModelFixture->get('uninitialized', 'fallback'));
    }

    public function testToArraySurvivesUninitializedPropertyGetters(): void
    {
        $uninitializedModelFixture = new UninitializedModelFixture(['title' => 'Hello'], $this->scheme());

        $array = $uninitializedModelFixture->toArray();

        $this->assertSame('Hello', $array['title']);
    }

    public function testGetReadsFieldValues(): void
    {
        $this->assertSame('Hello', $this->model(['title' => 'Hello'])->get('title'));
    }

    public function testGetReadsTheValueConvertedByTheField(): void
    {
        $scheme = $this->scheme(function (): FieldCollection {
            $field = new FieldFixture('title', ['type' => 'text', 'value' => 'raw']);
            $field->toValue = static fn(FieldFixture $field): string => 'returned:' . $field->value();
            return new FieldCollection(['title' => $field]);
        });

        $this->assertSame('returned:raw', new ModelFixture(['title' => 'raw'], $scheme)->get('title'));
    }

    public function testGetFallsBackToTheDataAndSupportsNestedKeys(): void
    {
        $model = $this->model(['extra' => ['nested' => 'deep']]);

        $this->assertSame(['nested' => 'deep'], $model->get('extra'));
        $this->assertSame('deep', $model->get('extra.nested'));
    }

    public function testGetReturnsTheDefaultForMissingKeys(): void
    {
        $model = $this->model();

        $this->assertNull($model->get('nothing'));
        $this->assertSame('default', $model->get('nothing', 'default'));
        $this->assertSame('default', $model->get('missing.nested.key', 'default'));
    }

    public function testGetDoesNotExposeInternalStateAsData(): void
    {
        $model = $this->model(['title' => 'Hello']);

        $this->assertSame('default', $model->get('dataAccessors', 'default'), 'The accessor cache must not leak through get().');
    }

    public function testGetIgnoresPropertiesAndMethodsWithoutAttributes(): void
    {
        $this->assertSame('default', $this->model()->get('internal', 'default'));
        $this->assertSame('from-data', $this->model(['internal' => 'from-data'])->get('internal'));
    }

    // set()

    public function testSetUsesMethodSetters(): void
    {
        $model = $this->model();

        $model->set('label', 'hello');

        $this->assertSame('HELLO', $model->get('label'));
    }

    public function testSetterCanBeRegisteredUnderACustomKey(): void
    {
        $model = $this->model();

        $model->set('mode', 'dark');

        $this->assertSame('dark', $model->get('mode'));
    }

    public function testSetUsesPropertySetters(): void
    {
        $model = $this->model();

        $model->set('slug', 'new-slug');

        $this->assertSame('new-slug', $model->get('slug'));
    }

    public function testSetRejectsGetterOnlyKeys(): void
    {
        $model = $this->model();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Cannot set getter-only key "summary"');

        $model->set('summary', 'overridden');
    }

    public function testSetRejectsGetterOnlyPropertyKeysUnderTheirCustomName(): void
    {
        $model = $this->model();

        $this->expectException(LogicException::class);

        $model->set('alias', 'overridden');
    }

    public function testSetStoresKeysOfPropertiesWithoutAttributesInTheData(): void
    {
        $model = $this->model();

        $model->set('internal', 'changed');

        $this->assertSame('internal-value', $model->internal);
        $this->assertSame(['internal' => 'changed'], $model->data());
    }

    public function testSetStoresUnknownKeysInTheData(): void
    {
        $model = $this->model();

        $model->set('custom', 'value');

        $this->assertSame('value', $model->get('custom'));
        $this->assertSame(['custom' => 'value'], $model->data());
    }

    public function testSetSupportsNestedKeys(): void
    {
        $model = $this->model(['extra' => ['keep' => 1]]);

        $model->set('extra.added', 2);

        $this->assertSame(['keep' => 1, 'added' => 2], $model->get('extra'));
    }

    public function testSetUpdatesTheFieldOnceFieldsAreLoaded(): void
    {
        $model = $this->model(['title' => 'Old']);
        $model->fields();

        $model->set('title', 'New');

        $this->assertSame('New', $model->get('title'));
        $this->assertSame('New', $model->fields()->get('title')?->value());
        $this->assertSame('New', $model->data()['title']);
    }

    #[DataProvider('fieldsLoadingProvider')]
    public function testSetStoresTheValueConvertedByTheField(bool $loadFields): void
    {
        $modelFixture = $this->trimmingModel(['title' => 'Old'], $loadFields);

        $modelFixture->set('title', '  padded  ');

        $this->assertSame('padded', $modelFixture->data()['title']);
        $this->assertSame('padded', $modelFixture->get('title'));
        $this->assertSame('padded', $modelFixture->fields()->get('title')?->value());
    }

    #[DataProvider('fieldsLoadingProvider')]
    public function testSetNeverValidates(bool $loadFields): void
    {
        $modelFixture = $this->validatingModel(['title' => 'Old'], $loadFields);

        $modelFixture->set('title', 'invalid');

        $this->assertSame('invalid', $modelFixture->data()['title']);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function fieldsLoadingProvider(): iterable
    {
        yield 'fields never loaded' => [false];
        yield 'fields already loaded' => [true];
    }

    #[DataProvider('fieldsLoadingProvider')]
    public function testSettersUpdateTheFieldWithTheSameName(bool $loadFields): void
    {
        $scheme = $this->scheme(static fn(): FieldCollection => new FieldCollection([
            'label'       => new FieldFixture('label', ['type' => 'text']),
            'extra.title' => new FieldFixture('extra.title', ['type' => 'text']),
        ]));

        $modelFixture = new ModelFixture(['label' => 'OLD', 'extra' => ['title' => 'Old']], $scheme);

        if ($loadFields) {
            $modelFixture->fields();
        }

        $this->assertSame('OLD', $modelFixture->get('label'));
        $this->assertSame('Old', $modelFixture->get('extra.title'));

        $modelFixture->set('label', 'new');
        $modelFixture->set('extra', ['title' => 'New']);

        $this->assertSame('NEW', $modelFixture->get('label'));
        $this->assertSame('New', $modelFixture->get('extra.title'));
    }

    // defaults()

    public function testDefaultsCanBeComputedAndAreNotScalarOnly(): void
    {
        $model = new class ([], $this->scheme()) extends ModelFixture {
            /**
             * @return array<string, DateTimeImmutable>
             */
            public static function defaults(): array
            {
                return ['date' => new DateTimeImmutable('2026-12-28')];
            }
        };

        $this->assertTrue($model->has('date'));
        $this->assertEquals(new DateTimeImmutable('2026-12-28'), $model->get('date'));
        $this->assertArrayNotHasKey('date', $model->data());
    }

    // validate()

    public function testValidateChecksAllTheFieldsOfNewModels(): void
    {
        $modelFixture = $this->validatingModel(['title' => 'invalid']);

        $this->expectException(ValidationException::class);

        $modelFixture->validate();
    }

    public function testValidateStoresTheValidatedValues(): void
    {
        $modelFixture = $this->validatingModel(['title' => 'valid']);

        $modelFixture->validate();

        $this->assertSame('VALID', $modelFixture->data()['title']);
    }

    public function testValidateStoresTheValuesOfTheFields(): void
    {
        $modelFixture = $this->validatingModel(['title' => 'default', 'subtitle' => null]);

        $modelFixture->validate();

        $this->assertSame(['title' => 'DEFAULT', 'subtitle' => ''], $modelFixture->data());
    }

    public function testValidateStoresTheDefaultAndEmptyValuesThatHaveBeenSet(): void
    {
        $modelFixture = $this->validatingModel([]);

        $modelFixture->setMultiple(['title' => 'default', 'subtitle' => null]);
        $modelFixture->validate();

        $this->assertSame(['title' => 'DEFAULT', 'subtitle' => ''], $modelFixture->data());
    }

    public function testValidateLeavesTheKeysWithAccessorsToTheirSetters(): void
    {
        $scheme = $this->scheme(static fn(): FieldCollection => new FieldCollection([
            'slug'    => new FieldFixture('slug', ['type' => 'text', 'required' => true]),
            'summary' => new FieldFixture('summary', ['type' => 'text', 'required' => true]),
        ]));

        $modelFixture = new ModelFixture([], $scheme);
        $modelFixture->validate();

        $this->assertSame([], $modelFixture->data());
    }

    public function testValidateCanCheckOnlyTheModifiedValues(): void
    {
        $modelFixture = $this->validatingModel(['title' => 'invalid']);

        $modelFixture->set('subtitle', 'new');
        $modelFixture->validate(onlyModified: true);

        $this->assertSame('invalid', $modelFixture->data()['title']);

        $modelFixture->set('title', 'invalid');

        $this->expectException(ValidationException::class);

        $modelFixture->validate(onlyModified: true);
    }

    // toStoredData()

    public function testToStoredDataDoesNotValidateNorChangeTheModel(): void
    {
        $modelFixture = $this->validatingModel([]);

        $modelFixture->set('title', 'invalid');

        $this->assertSame(['title' => 'invalid'], $modelFixture->toStoredData());
        $this->assertSame(['title' => 'invalid'], $modelFixture->data());
    }

    public function testToStoredDataLeavesTheDataAsTheyAreIfNothingHasBeenSet(): void
    {
        $this->assertSame(['subtitle' => ''], $this->validatingModel(['subtitle' => ''])->toStoredData());
    }

    // __clone()

    public function testClonesHaveTheirOwnFields(): void
    {
        $model = $this->model(['title' => 'Old']);
        $model->fields();

        $clone = clone $model;
        $clone->set('title', 'New');

        $this->assertSame($clone, $clone->fields()->model());
        $this->assertSame('Old', $model->get('title'));
        $this->assertSame('New', $clone->get('title'));
    }

    public function testSetThroughAFieldKeyIsVisibleToSubsequentGets(): void
    {
        $model = $this->model(['title' => 'Old']);

        $this->assertSame('Old', $model->get('title'));
        $model->set('title', 'New');

        $this->assertSame('New', $model->get('title'));
    }

    public function testSetMultipleAndGetMultiple(): void
    {
        $model = $this->model();

        $model->setMultiple(['custom' => 1, 'other' => 2, 'slug' => 'multi']);

        $this->assertSame(['custom' => 1, 'other' => 2, 'slug' => 'multi'], $model->getMultiple(['custom', 'other', 'slug']));
    }

    // __call()

    public function testCallReturnsGettersFieldsAndData(): void
    {
        $model = $this->model(['title' => 'Hello', 'extra' => 'x']);

        $this->assertSame('Summary of Hello', $model->summary());
        $this->assertSame('Hello', $model->title());
        $this->assertSame('x', $model->extra());
    }

    public function testCallFailsOnUnknownMethods(): void
    {
        $model = $this->model();

        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessageIsOrContains('Call to undefined method ' . ModelFixture::class . '::nothing()');

        $model->nothing();
    }

    // toArray()

    public function testToArrayMergesDataAndExportedGettersSortedByKey(): void
    {
        $model = $this->model(['zeta' => 1, 'alpha' => 2]);

        $array = $model->toArray();

        $keys = array_keys($array);
        $sorted = $keys;
        sort($sorted);

        $this->assertSame($sorted, $keys);
        $this->assertSame(1, $array['zeta']);
        $this->assertSame(2, $array['alpha']);
        $this->assertSame('initial-slug', $array['slug']);
        $this->assertSame('Summary of nothing', $array['summary']);
    }

    public function testToArrayOmitsNonExportedGetters(): void
    {
        $array = $this->model()->toArray();

        $this->assertArrayNotHasKey('hidden', $array);
        $this->assertArrayNotHasKey('alias', $array);
        $this->assertArrayNotHasKey('data', $array);
    }

    public function testToArrayRemovesDataThatShadowsANonExportedGetter(): void
    {
        $array = $this->model(['hidden' => 'from-data'])->toArray();

        $this->assertArrayNotHasKey('hidden', $array);
    }

    public function testToArrayGettersTakePrecedenceOverData(): void
    {
        $array = $this->model(['slug' => 'from-data'])->toArray();

        $this->assertSame('initial-slug', $array['slug']);
    }

    public function testToArrayOmitsPropertiesWithoutAttributes(): void
    {
        $this->assertArrayNotHasKey('internal', $this->model()->toArray());
    }

    public function testToArrayDoesNotExportTheApplicationInstance(): void
    {
        $array = $this->model()->toArray();

        $this->assertArrayNotHasKey('app', $array, 'Exporting a model should never carry the whole application along.');
    }

    // Helpers

    /**
     * @param array<string, mixed> $data
     */
    private function model(array $data = []): ModelFixture
    {
        return new ModelFixture($data, $this->scheme());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function trimmingModel(array $data, bool $loadFields = false): ModelFixture
    {
        $modelFixture = new ModelFixture($data, $this->scheme(static function (): FieldCollection {
            $field = new FieldFixture('title', ['type' => 'text']);
            $field->normalizeValue = static fn(FieldFixture $field, mixed $value): string => trim((string) $value);
            return new FieldCollection(['title' => $field]);
        }));

        if ($loadFields) {
            $modelFixture->fields();
        }

        return $modelFixture;
    }

    /**
     * Get a model with two fields saving values in uppercase and rejecting the value `invalid`
     *
     * @param array<string, mixed> $data
     */
    private function validatingModel(array $data, bool $loadFields = false): ModelFixture
    {
        $modelFixture = new ModelFixture($data, $this->scheme(static function (): FieldCollection {
            $fields = [
                'title'    => new FieldFixture('title', ['type' => 'text', 'default' => 'default']),
                'subtitle' => new FieldFixture('subtitle', ['type' => 'text']),
            ];

            foreach ($fields as $field) {
                $field->validateValue = static fn(FieldFixture $field, mixed $value): string => $value === 'invalid'
                    ? throw new ValidationException('Invalid value')
                    : strtoupper((string) $value);
            }

            return new FieldCollection($fields);
        }));

        if ($loadFields) {
            $modelFixture->fields();
        }

        return $modelFixture;
    }

    /**
     * @param (callable(): FieldCollection)|null $fields
     */
    private function scheme(?callable $fields = null): Scheme
    {
        $fields ??= static fn(): FieldCollection => new FieldCollection([
            'title' => new FieldFixture('title', ['type' => 'text']),
        ]);

        $scheme = $this->createStub(Scheme::class);
        $scheme->method('fields')->willReturnCallback($fields);
        $scheme->method('fieldNames')->willReturnCallback(static fn(): array => $fields()->keys());
        $scheme->method('hasField')->willReturnCallback(static fn(string $name): bool => $fields()->has($name));
        $scheme->method('field')->willReturnCallback(static fn(string $name): ?Field => $fields()->get($name));
        return $scheme;
    }
}
