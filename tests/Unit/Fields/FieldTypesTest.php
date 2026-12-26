<?php

namespace Formwork\Tests\Unit\Fields;

use Formwork\App;
use Formwork\Collections\Collection;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Fields\Types\ArrayField;
use Formwork\Fields\Types\DateField;
use Formwork\Fields\Types\EmailField;
use Formwork\Fields\Types\PageField;
use Formwork\Fields\Values\DateValue;
use Formwork\Fields\Values\MarkdownValue;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Field::class)]
#[UsesApplication]
final class FieldTypesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // `FieldFactory` is registered lazily by the schemes service loader
        App::instance()->getService(Schemes::class);
    }

    #[DataProvider('stringFieldTypeProvider')]
    public function testFieldsExpectingStringsRejectArrays(string $type): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type]);

        // Like a value submitted as `field[]=value`
        $field->set('value', ['value']);

        $this->assertFalse($field->isValid());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('numericValueProvider')]
    public function testNumericFieldsValidateMinimumMaximumAndStep(string $type, array $data, string $value, bool $expected): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type, ...$data]);

        $field->set('value', $value);

        $this->assertSame($expected, $field->isValid());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string, bool}>
     */
    public static function numericValueProvider(): iterable
    {
        foreach (['number', 'range', 'duration'] as $type) {
            yield "{$type}: a multiple of an integer step" => [$type, ['step' => 2], '4', true];
            yield "{$type}: a decimal value with an integer step" => [$type, ['step' => 1], '2.5', false];
            yield "{$type}: a multiple of a decimal step" => [$type, ['step' => 0.5], '1.5', true];
            // `0.3 / 0.1` is not exactly 3 in floating point arithmetic
            yield "{$type}: a multiple of a step not representable in floating point" => [$type, ['step' => 0.1], '0.3', true];
            yield "{$type}: a value that is not a multiple of a decimal step" => [$type, ['step' => 0.5], '1.25', false];
            yield "{$type}: a multiple of the step from the minimum" => [$type, ['min' => 0.25, 'step' => 0.5], '0.75', true];
            yield "{$type}: a multiple of the step not from the minimum" => [$type, ['min' => 0.25, 'step' => 0.5], '1', false];
            yield "{$type}: a negative multiple of the step" => [$type, ['step' => 0.5], '-1.5', true];
            yield "{$type}: a multiple of a very small step" => [$type, ['step' => 0.000001], '0.000003', true];
            yield "{$type}: a value that is not a multiple of a very small step" => [$type, ['step' => 0.000001], '0.0000035', false];
            yield "{$type}: a multiple of a very small step in exponential notation" => [$type, ['step' => 1e-10], '3e-10', true];
            yield "{$type}: a value that is not a multiple of a very small step in exponential notation" => [$type, ['step' => 1e-10], '3.5e-10', false];
            yield "{$type}: a multiple of a very small step from a very small minimum" => [$type, ['min' => 0.0000001, 'step' => 0.000001], '0.0000031', true];
            yield "{$type}: a value below a very small minimum" => [$type, ['min' => 0.000001], '0.0000005', false];
            // Like in browsers, steps that are not positive numbers fall back to 1
            yield "{$type}: an integer with a zero step" => [$type, ['step' => 0], '2', true];
            yield "{$type}: a decimal value with a zero step" => [$type, ['step' => 0], '2.5', false];
            yield "{$type}: a decimal value with a negative step" => [$type, ['step' => -1], '2.5', false];
            yield "{$type}: a value below a decimal minimum" => [$type, ['min' => 0.5], '0.25', false];
            yield "{$type}: a value above a decimal maximum" => [$type, ['max' => 1.5], '2', false];
            yield "{$type}: a value within decimal bounds" => [$type, ['min' => 0.5, 'max' => 1.5], '1', true];
        }
    }

    public function testStepMismatchErrorsShowDecimalSteps(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'number', 'step' => 0.5]);

        $field->set('value', '0.75');

        $this->assertStringContainsString('0.5', (string) $field->getValidationError());
    }

    #[DataProvider('patternValueProvider')]
    public function testFieldPatternsWorkWithAnyCharacter(string $pattern, string $value, bool $expected): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'text', 'pattern' => $pattern]);

        $field->set('value', $value);

        $this->assertSame($expected, $field->isValid());
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function patternValueProvider(): iterable
    {
        yield 'a slash' => ['\d+/\d+', '1/2', true];
        yield 'a value not matching a pattern with a slash' => ['\d+/\d+', '12', false];
        yield 'a literal dollar' => ['\d+\$', '5$', true];
        yield 'a value not matching a pattern with a literal dollar' => ['\d+\$', '5', false];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('lengthProvider')]
    public function testLengthsAreCountedInCharacters(string $type, array $data, string $value, bool $expected): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type, ...$data]);

        $field->set('value', $value);

        $this->assertSame($expected, $field->isValid());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string, bool}>
     */
    public static function lengthProvider(): iterable
    {
        foreach (['text', 'textarea', 'slug'] as $type) {
            yield "{$type}: accented characters within the maximum length" => [$type, ['maxLength' => 3], 'èèè', true];
            yield "{$type}: accented characters over the maximum length" => [$type, ['maxLength' => 3], 'èèèè', false];
            yield "{$type}: non-Latin characters within the maximum length" => [$type, ['maxLength' => 3], '日本語', true];
            yield "{$type}: accented characters below the minimum length" => [$type, ['minLength' => 4], 'èèè', false];
            yield "{$type}: accented characters at the minimum length" => [$type, ['minLength' => 3], 'èèè', true];
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('optionValueProvider')]
    public function testFieldsAcceptOnlyTheirAllowedValues(string $type, array $data, mixed $value, bool $expected): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type, ...$data]);

        $field->set('value', $value);

        $this->assertSame($expected, $field->isValid());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, mixed, bool}>
     */
    public static function optionValueProvider(): iterable
    {
        $toggle = ['options' => [1 => 'Enabled', 0 => 'Disabled']];
        $schemes = ['options' => ['light' => 'Light', 'dark' => 'Dark']];

        yield 'select: an option with an icon' => ['select', ['options' => ['dark' => ['label' => 'Dark', 'icon' => 'circle']]], 'dark', true];
        yield 'togglegroup: a submitted enabled option' => ['togglegroup', $toggle, '1', true];
        yield 'togglegroup: a submitted disabled option' => ['togglegroup', $toggle, '0', true];
        yield 'togglegroup: a boolean option' => ['togglegroup', $toggle, true, true];
        yield 'togglegroup: a string option' => ['togglegroup', $schemes, 'dark', true];
        yield 'togglegroup: an option with an icon' => ['togglegroup', ['options' => ['dark' => ['label' => 'Dark', 'icon' => 'circle']]], 'dark', true];
        yield 'togglegroup: no value' => ['togglegroup', $schemes, null, true];
        yield 'togglegroup: a missing numeric option' => ['togglegroup', $toggle, '2', false];
        yield 'togglegroup: a missing string option' => ['togglegroup', $schemes, 'blue', false];
        yield 'togglegroup: an array' => ['togglegroup', $schemes, ['dark'], false];
        yield 'togglegroup: a truthy value that is not an option' => ['togglegroup', $toggle, 'true', false];
        yield 'page: no value' => ['page', [], '', true];
        yield 'page: no value if required' => ['page', ['required' => true], '', false];
        yield 'page: the site' => ['page', ['allowSite' => true], '', true];
        yield 'page: a missing value where the site is allowed' => ['page', ['allowSite' => true], null, false];
        yield 'template: an existing template' => ['template', [], 'page', true];
        yield 'template: no value' => ['template', [], '', true];
        yield 'template: a missing template' => ['template', [], 'missing', false];
        yield 'template: an array' => ['template', [], ['page'], false];
        yield 'tags: a list of tags' => ['tags', [], ['news', 'ideas'], true];
        yield 'tags: tags separated by commas' => ['tags', [], 'news, ideas', true];
        yield 'tags: numeric tags' => ['tags', [], [2024, 1.5], true];
        yield 'tags: nested arrays' => ['tags', [], [['news']], false];
        yield 'tags: booleans' => ['tags', [], [true], false];
    }

    /**
     * @param array<string, mixed> $parent
     */
    #[DataProvider('slugProvider')]
    public function testSlugsMustBeUniqueInTheParentPage(array $parent, ?string $route, string $slug, bool $valid): void
    {
        $fieldFactory = App::instance()->getService(FieldFactory::class);

        $fields = new FieldCollection();
        $fields->set('slug', $fieldFactory->make('slug', ['type' => 'slug', 'root' => 'parent'], $fields));
        $fields->set('parent', $fieldFactory->make('parent', $parent, $fields));
        $fields->setValues(['slug' => $slug, 'parent' => $route]);

        $this->assertSame($valid, $fields->get('slug')?->isValid());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string|null, string, bool}>
     */
    public static function slugProvider(): iterable
    {
        $page = ['type' => 'page', 'allowSite' => true];

        yield 'new at the first level' => [$page, '', 'new', true];
        yield 'existing at the first level' => [$page, '', 'about', false];
        yield 'new in a page' => [$page, '/blog/', 'about', true];
        yield 'missing parent' => [$page, '/missing/', 'new', false];
        yield 'no parent where the site is not allowed' => [['type' => 'page'], '', 'new', false];
        yield 'parent that is not a page' => [['type' => 'text'], '', 'new', false];
    }

    public function testPageFieldsReturnThePageOrNull(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'page', 'allowSite' => true]);
        $page = App::instance()->site()->pages()->find('/about/');
        $this->assertInstanceOf(Page::class, $page);

        foreach ([$page, '/about/'] as $value) {
            $field->set('value', $value);
            $this->assertSame('/about/', $field->value());
            $this->assertSame($page, $field->toValue());
        }

        foreach (['', null, '/missing/'] as $value) {
            $field->set('value', $value);
            $this->assertNull($field->toValue());
        }
    }

    public function testOptionsOfPageFieldsAreTheSameWithoutCreatingThePages(): void
    {
        $pages = App::instance()->site()->pages();
        $options = static function (?PageCollection $collection): array {
            $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'page', 'collection' => $collection]);
            return $field instanceof PageField ? $field->options() : [];
        };

        $this->assertSame($options($pages->all()), $options(null));
        $this->assertSame($pages->all()->keys(), array_keys($options(null)));
        $this->assertSame(['title', 'level', 'icon', 'childrenTemplates'], array_keys($options(null)['/about/']));
        $this->assertSame(['/about/'], array_keys($options($pages->where('route', '/about/')->get())));
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('plainValueProvider')]
    public function testValuesHaveTheSameTypeWhateverIsWritten(string $type, array $data, mixed $value, mixed $expected): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type, ...$data]);
        $field->set('value', $value);

        $this->assertSame($expected, $field->toValue());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, mixed, mixed}>
     */
    public static function plainValueProvider(): iterable
    {
        foreach (['text', 'textarea', 'email', 'password', 'slug', 'color'] as $type) {
            yield "{$type}: string" => [$type, [], 'a', 'a'];
            yield "{$type}: number" => [$type, [], 2024, '2024'];
            yield "{$type}: missing" => [$type, [], null, ''];
            yield "{$type}: not valid" => [$type, [], ['a'], ''];
        }

        foreach (['number', 'range', 'duration'] as $type) {
            yield "{$type}: number" => [$type, [], 0, 0];
            yield "{$type}: numeric string" => [$type, [], '1.5', 1.5];
            yield "{$type}: empty" => [$type, [], '', null];
            yield "{$type}: not valid" => [$type, [], 'a', null];
        }

        yield 'checkbox: string' => ['checkbox', [], 'yes', true];
        yield 'checkbox: missing' => ['checkbox', [], null, false];
        yield 'checkbox: not valid' => ['checkbox', [], ['a'], false];

        yield 'select: string' => ['select', [], 'a', 'a'];
        yield 'select: number' => ['select', [], '5', 5];
        yield 'select: missing' => ['select', [], null, ''];
        yield 'select: not valid' => ['select', [], ['a'], ''];

        yield 'togglegroup: string' => ['togglegroup', [], 'a', 'a'];
        yield 'togglegroup: boolean' => ['togglegroup', [], 0, false];
        yield 'togglegroup: number' => ['togglegroup', [], '5', 5];
        yield 'togglegroup: empty' => ['togglegroup', [], '', null];
        yield 'togglegroup: not valid' => ['togglegroup', [], ['a'], null];

        yield 'array: list' => ['array', [], ['a', 2], ['a', '2']];
        yield 'array: associative' => ['array', ['associative' => true, 'items' => ['type' => 'number']], ['a' => '1', 'b' => 'c'], ['a' => 1, 'b' => null]];
        yield 'array: keys with the same slug' => ['array', ['associative' => true], ['a b' => 'x', 'a-b' => 'y'], ['a b' => 'x', 'a-b' => 'y']];
        yield 'array: missing' => ['array', [], null, []];
        yield 'array: not valid' => ['array', [], 'a', []];

        yield 'page: missing' => ['page', [], null, null];
        yield 'page: not valid' => ['page', [], ['a'], null];
        yield 'template: missing' => ['template', [], null, null];
        yield 'template: not valid' => ['template', [], ['a'], null];
    }

    public function testDatesHaveAValueAlsoWhenTheyAreMissingOrNotValid(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'date']);

        foreach (['2024-05-06 07:08:00' => '2024-05-06', '' => '', 'not a date' => ''] as $value => $expected) {
            $field->set('value', $value);
            $date = $field->toValue();

            $this->assertInstanceOf(DateValue::class, $date);
            $this->assertSame($expected, (string) $date);
            $this->assertSame($expected === '', $date->isEmpty());
        }

        $field->set('value', '2024-05-06 07:08:00');
        $this->assertSame('2024-05-06T07:08', $field->toValue()->toDateTimeString());
        $this->assertSame('06/05/2024', $field->toValue()->format('DD/MM/YYYY'));

        $field->set('value', null);
        $this->assertNull($field->toValue()->toTimestamp());
        $this->assertSame(['', '', ''], [$field->toValue()->format('DD/MM/YYYY'), $field->toValue()->toTimeDistance(), $field->toValue()->toDateTimeString()]);
    }

    public function testMarkdownIsConvertedToHtmlAndPlainText(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'markdown']);

        $field->set('value', 'Some *text*');
        $markdown = $field->toValue();

        $this->assertInstanceOf(MarkdownValue::class, $markdown);
        $this->assertFalse($markdown->isEmpty());
        $this->assertSame('Some *text*', $markdown->toMarkdown());
        $this->assertSame('<p>Some <em>text</em></p>', trim((string) $markdown));
        $this->assertSame('Some text', trim($markdown->toPlainText()));

        $field->set('value', null);
        $this->assertTrue($field->toValue()->isEmpty());
        $this->assertSame('', trim((string) $field->toValue()));
    }

    public function testTagsAreReadFromListsAndStrings(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'tags']);

        foreach ([['a', 2024, ['b']], 'a, 2024'] as $value) {
            $field->set('value', $value);
            $this->assertInstanceOf(Collection::class, $field->toValue());
            $this->assertSame(['a', '2024'], $field->toValue()->toArray());
        }

        $field->set('value', null);
        $this->assertSame([], $field->toValue()->toArray());
    }

    public function testArrayItemsThatAreNotValidKeepTheirErrorsInsteadOfThrowing(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'array', 'items' => ['type' => 'number'], 'value' => [1, 'a']]);

        $this->assertInstanceOf(ArrayField::class, $field);
        $this->assertSame([true, false], array_values($field->items()->map(static fn(Field $item): bool => $item->isValid())->toArray()));
    }

    public function testArrayItemsAreValidated(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'array', 'items' => ['type' => 'number'], 'value' => ['1', '', '2.5']]);

        $this->assertSame([1, 2.5], array_values($field->validate()->value()));

        $field->set('value', ['1', 'a']);
        $this->assertFalse($field->isValid());
    }

    public function testArrayItemsWithoutATypeAreNotValidated(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'array', 'value' => [1, [2, 3]]]);

        $this->assertSame([1, [2, 3]], $field->validate()->value());
    }

    public function testEmptyArrayItemsAreKeptOnlyIfAllowed(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', [
            'type'             => 'array',
            'associative'      => true,
            'allowEmptyValues' => true,
            'value'            => ['a' => 'A', 'b' => ''],
        ]);

        $this->assertSame(['a' => 'A', 'b' => ''], $field->validate()->value());

        $field->set('allowEmptyValues', false);
        $this->assertSame(['a' => 'A'], $field->validate()->value());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('savedValueProvider')]
    public function testValuesReturnedByAFieldCanBeSetAgain(string $type, array $data, mixed $value): void
    {
        $files = new FileCollection([new File('/files/a.txt'), new File('/files/b.txt'), new File('/files/c.txt')]);

        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type, 'options' => $files, ...$data, 'value' => $value]);

        $field->set('value', $field->toValue());

        $this->assertSame($value, $field->validate()->value());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, mixed}>
     */
    public static function savedValueProvider(): iterable
    {
        yield 'date' => ['date', ['time' => false], '2024-02-01'];
        yield 'date and time' => ['date', [], '2024-02-01 10:30:15'];
        yield 'missing date' => ['date', [], null];
        yield 'markdown' => ['markdown', [], "# Title\n\n**Text**"];
        yield 'tags' => ['tags', [], ['a', 'b']];
        yield 'file' => ['file', [], 'a.txt'];
        yield 'files' => ['files', [], ['a.txt', 'c.txt']];
        yield 'template' => ['template', [], 'page'];
        yield 'array of dates' => ['array', ['items' => ['type' => 'date', 'time' => false]], ['2024-02-01', '2024-03-01']];
    }

    public function testNumericTagsAreConvertedToStrings(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'tags', 'pattern' => '\d+']);

        $field->set('value', [2024, 'news']);
        $field->validate();

        $this->assertSame(['2024'], $field->value());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('timestampDateProvider')]
    public function testDatesAcceptTimestamps(array $data, string $expected): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'date', ...$data]);

        // Like an unquoted YAML date
        $field->set('value', 946729800);
        $field->validate();

        $this->assertSame($expected, $field->value());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function timestampDateProvider(): iterable
    {
        yield 'with time' => [[], '2000-01-01 12:30:00'];
        yield 'without time' => [['time' => false], '2000-01-01'];
    }

    public function testTimestampDatesAreConvertedToTimestamps(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'date']);

        // Page values are not validated when read from the frontmatter
        $field->set('value', 946729800);

        $this->assertInstanceOf(DateField::class, $field);
        $this->assertSame(946729800, $field->toValue()->toTimestamp());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function stringFieldTypeProvider(): iterable
    {
        yield 'email' => ['email'];
        yield 'color' => ['color'];
        yield 'date' => ['date'];
        yield 'page' => ['page'];
        yield 'template' => ['template'];
        yield 'text' => ['text'];
        yield 'textarea' => ['textarea'];
        yield 'slug' => ['slug'];
        yield 'select' => ['select'];
    }

    #[DataProvider('fieldTypeProvider')]
    public function testEveryTypeCanBeCreatedAndReadWithoutAValue(string $type): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type, 'options' => null]);

        $this->assertSame($type, $field->type());
        $this->assertInstanceOf(App::instance()->fieldTypes()->get($type), $field);
        $this->assertTrue($field->isValid());
        $this->assertTrue($field->isEmpty() || $field->value() === false);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fieldTypeProvider(): iterable
    {
        foreach (['array', 'checkbox', 'color', 'date', 'duration', 'email', 'file', 'files', 'image', 'images', 'markdown', 'number', 'page', 'page.imagepicker', 'password', 'range', 'select', 'slug', 'tags', 'template', 'text', 'textarea', 'togglegroup', 'upload'] as $type) {
            yield $type => [$type];
        }
    }

    public function testEmailFieldsHaveTheLimitsOfTextFields(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'email', 'maxLength' => 15, 'pattern' => '.+@example\.com']);

        $this->assertInstanceOf(EmailField::class, $field);

        foreach (['me@example.com' => true, 'me@example.org' => false, 'someone.else@example.com' => false, 'me' => false] as $value => $expected) {
            $field->set('value', $value);
            $this->assertSame($expected, $field->isValid(), $value);
        }
    }
}
