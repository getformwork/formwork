<?php

namespace Formwork\Tests\Unit\Fields;

use Formwork\App;
use Formwork\Collections\Collection;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Fields\Types\ArrayField;
use Formwork\Fields\Types\DateField;
use Formwork\Fields\Types\EmailField;
use Formwork\Fields\Types\PageField;
use Formwork\Fields\Types\SlugField;
use Formwork\Fields\Types\UploadField;
use Formwork\Fields\Values\DateValue;
use Formwork\Fields\Values\MarkdownValue;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Http\Files\UploadedFile;
use Formwork\Images\Image;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollection;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Field::class)]
#[CoversNamespace('Formwork\Fields\Types')]
#[CoversNamespace('Formwork\Fields\Values')]
#[CoversClass(App::class)]
#[UsesApplication]
final class FieldTypesTest extends TestCase
{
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
        yield 'togglegroup: a decimal option' => ['togglegroup', ['options' => ['1.5' => 'One and a half']], 1.5, true];
        yield 'select: a number written with leading zeros' => ['select', ['options' => ['00100' => 'Rome']], '00100', true];
        yield 'select: a number without its leading zeros' => ['select', ['options' => ['00100' => 'Rome']], 100, false];
        yield 'select: a decimal option' => ['select', ['options' => ['1.5' => 'One and a half']], 1.5, true];
        yield 'select: an array' => ['select', ['options' => ['a' => 'A']], ['a'], false];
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
        yield 'tags: as many as the limit' => ['tags', ['limit' => 2], 'news, ideas', true];
        yield 'tags: more than the limit' => ['tags', ['limit' => 2], 'news, ideas, books', false];
        yield 'tags: as many as the limit and a trailing comma' => ['tags', ['limit' => 2], 'news, ideas,', true];
        yield 'array: a collection' => ['array', [], new Collection(['a', 'b']), true];
        yield 'array: a string' => ['array', [], 'a, b', false];
        yield 'checkbox: a true value' => ['checkbox', [], 'on', true];
        yield 'checkbox: a value neither true nor false' => ['checkbox', [], 'maybe', false];
        yield 'duration: a known unit' => ['duration', ['unit' => 'hours'], 2, true];
        yield 'duration: an unknown unit' => ['duration', ['unit' => 'decades'], 2, false];
        yield 'file: a name' => ['file', [], 'photo.jpg', true];
        yield 'file: an array' => ['file', [], ['photo.jpg'], false];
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
        $page = App::instance()->site()->content('pages')->find('/about/');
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
        $pages = App::instance()->site()->content('pages');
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
        yield 'select: decimal number' => ['select', [], '1.5', '1.5'];
        yield 'select: number with leading zeros' => ['select', [], '00100', '00100'];
        yield 'select: missing' => ['select', [], null, ''];
        yield 'select: not valid' => ['select', [], ['a'], ''];

        yield 'togglegroup: string' => ['togglegroup', [], 'a', 'a'];
        yield 'togglegroup: boolean' => ['togglegroup', [], 0, false];
        yield 'togglegroup: number' => ['togglegroup', [], '5', 5];
        yield 'togglegroup: enabled or disabled' => ['togglegroup', ['options' => [1 => 'Enabled', 0 => 'Disabled']], '1', true];
        yield 'togglegroup: one of many numbers' => ['togglegroup', ['options' => [1 => 'One', 2 => 'Two', 3 => 'Three']], '1', 1];
        yield 'togglegroup: word meaning true' => ['togglegroup', ['options' => ['on' => 'On', 'off' => 'Off']], 'on', 'on'];
        yield 'togglegroup: empty' => ['togglegroup', [], '', null];
        yield 'togglegroup: not valid' => ['togglegroup', [], ['a'], null];

        yield 'array: list' => ['array', [], ['a', 2], ['a', '2']];
        yield 'array: nested lists' => ['array', [], [['a', 2], 'b'], [['a', 2], 'b']];
        yield 'array: nested lists where numbers are expected' => ['array', ['items' => ['type' => 'number']], [['a', 2], '1'], [null, 1]];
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

    public function testDatesCannotBeFormattedWithAnUnknownTypeOfFormat(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'date']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid date format type');

        $field->toValue()->format('Y', 'unknown');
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

        foreach ([['a', 2024, ['b']], 'a, 2024', "a,\u{a0}2024\u{3000}"] as $value) {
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

        $this->assertSame([1, 2.5], $field->validate()->value());

        $field->set('value', ['1', 'a']);
        $this->assertFalse($field->isValid());
    }

    public function testArrayItemsWithoutATypeAreNotValidated(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'array', 'value' => [1, [2, 3]]]);

        $this->assertSame([1, [2, 3]], $field->validate()->value());
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<array-key, mixed> $expected
     */
    #[DataProvider('emptyItemProvider')]
    public function testListsHaveNoGapsWithoutTheEmptyItems(bool $associative, array $value, array $expected): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'array', 'associative' => $associative, 'value' => $value]);

        $this->assertSame($expected, $field->validate()->value());
    }

    /**
     * @return iterable<string, array{bool, array<array-key, mixed>, array<array-key, mixed>}>
     */
    public static function emptyItemProvider(): iterable
    {
        yield 'list' => [false, ['a', '', 'c'], ['a', 'c']];
        yield 'list with only empty items' => [false, ['', ''], []];
        yield 'pairs' => [false, ['a' => 'A', 'b' => '', 'c' => 'C'], ['a' => 'A', 'c' => 'C']];
        yield 'pairs with numeric keys' => [true, ['Zero', '', 'Two'], [0 => 'Zero', 2 => 'Two']];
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
        yield 'tag zero' => ['tags', [], ['0', '1']];
        yield 'file' => ['file', [], 'a.txt'];
        yield 'files' => ['files', [], ['a.txt', 'c.txt']];
        yield 'template' => ['template', [], 'page'];
        yield 'select: a decimal option' => ['select', ['options' => ['1.5' => 'One and a half']], '1.5'];
        yield 'select: a number with leading zeros' => ['select', ['options' => ['00100' => 'Rome']], '00100'];
        yield 'togglegroup: a boolean' => ['togglegroup', ['options' => [1 => 'Enabled', 0 => 'Disabled']], false];
        yield 'togglegroup: one of many numbers' => ['togglegroup', ['options' => [1 => 'One', 2 => 'Two', 3 => 'Three']], 1];
        yield 'togglegroup: a word meaning false' => ['togglegroup', ['options' => ['on' => 'On', 'off' => 'Off']], 'off'];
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

    public function testImageFieldsReturnOnlyTheImagesOfTheModel(): void
    {
        $image = $this->createStub(Image::class);
        $image->method('name')->willReturn('photo.jpg');

        $file = $this->createStub(File::class);
        $file->method('name')->willReturn('document.pdf');

        $files = new FileCollection(['photo.jpg' => $image, 'document.pdf' => $file]);

        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'image', 'options' => $files]);

        foreach (['photo.jpg' => $image, 'document.pdf' => null, 'missing.jpg' => null, '' => null] as $name => $expected) {
            $field->set('value', $name);
            $this->assertSame($expected, $field->toValue(), $name);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param int|list<int>        $errors Upload errors of the files, in a list if there is more than one
     */
    #[DataProvider('uploadProvider')]
    public function testUploadsAreValidated(array $data, array|int $errors, ?string $expectedError): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'upload', ...$data]);
        $field->set('value', is_array($errors) ? array_map($this->uploadedFile(...), $errors) : $this->uploadedFile($errors));

        if ($expectedError !== null) {
            $this->expectException(ValidationException::class);
            $this->expectExceptionMessageIsOrContains($expectedError);
        }

        $field->validate();

        $this->assertTrue($field->isValidated());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int|list<int>, ?string}>
     */
    public static function uploadProvider(): iterable
    {
        $multiple = ['multiple' => true];
        $required = ['required' => true];

        yield 'a file' => [$required, UPLOAD_ERR_OK, null];
        yield 'no file' => [[], UPLOAD_ERR_NO_FILE, null];
        yield 'no file in a required field' => [$required, UPLOAD_ERR_NO_FILE, 'cannot be empty'];
        yield 'multiple files' => [$multiple + $required, [UPLOAD_ERR_OK, UPLOAD_ERR_OK], null];
        yield 'multiple files, all missing' => [$multiple, [UPLOAD_ERR_NO_FILE], null];
        yield 'multiple files, all missing in a required field' => [$multiple + $required, [UPLOAD_ERR_NO_FILE], 'cannot be empty'];
        yield 'multiple files where only one is accepted' => [[], [UPLOAD_ERR_OK], 'Expected an instance of'];
        yield 'a file where a list is expected' => [$multiple, UPLOAD_ERR_OK, 'Expected an array of'];
        yield 'multiple files with a fixed name' => [$multiple + ['filename' => 'photo'], [UPLOAD_ERR_OK], 'cannot have a filename set'];
        yield 'a type of file which is not allowed' => [['accept' => ['.jpg', '.exe']], UPLOAD_ERR_OK, 'Found unallowed MIME types'];
    }

    public function testUploadsWithOtherValuesInTheListAreNotValid(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'upload', 'multiple' => true]);
        $field->set('value', [$this->uploadedFile(UPLOAD_ERR_OK), 'photo.jpg']);

        $this->assertFalse($field->isValid());
    }

    public function testSlugsMustBeUniqueAmongTheSiblingsOfTheirPage(): void
    {
        $page = App::instance()->site()->content('pages')->find('/about/');
        $this->assertInstanceOf(Page::class, $page);

        $fields = new FieldCollection();
        $field = App::instance()->getService(FieldFactory::class)->make('slug', ['type' => 'slug'], $fields);

        $field->set('value', 'blog');
        $this->assertTrue($field->isValid());

        $fields->setModel($page);

        foreach (['about' => true, 'new' => true, 'blog' => false] as $slug => $expected) {
            $field->set('value', $slug);
            $this->assertSame($expected, $field->isValid(), $slug);
        }
    }

    public function testSlugsCanBeObtainedFromAnotherField(): void
    {
        $fieldFactory = App::instance()->getService(FieldFactory::class);

        $fields = new FieldCollection();
        $title = $fieldFactory->make('title', ['type' => 'text'], $fields);
        $fields->set('title', $title);

        foreach (['title' => $title, 'missing' => null, '' => null] as $source => $expected) {
            $field = $fieldFactory->make('slug', ['type' => 'slug', 'source' => $source !== '' ? $source : null], $fields);
            $this->assertInstanceOf(SlugField::class, $field);
            $this->assertSame($expected, $field->source(), $source);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('optionProvider')]
    public function testOptionsCanBeChangedFromTheirDefaults(string $type, string $method, mixed $default, array $data, mixed $expected): void
    {
        $fieldFactory = App::instance()->getService(FieldFactory::class);

        $this->assertEquals($default, $fieldFactory->make('field', ['type' => $type])->{$method}());
        $this->assertSame($expected, $fieldFactory->make('field', ['type' => $type, ...$data])->{$method}());
    }

    /**
     * @return iterable<string, array{string, string, mixed, array<string, mixed>, mixed}>
     */
    public static function optionProvider(): iterable
    {
        $files = new FileCollection();

        yield 'duration intervals' => ['duration', 'intervals', ['days', 'hours', 'minutes', 'seconds'], ['intervals' => ['hours']], ['hours']];
        yield 'markdown rows' => ['markdown', 'rows', 15, ['rows' => 3], 3];
        yield 'range ticks' => ['range', 'ticks', false, ['ticks' => true], true];
        yield 'slug auto-update' => ['slug', 'autoUpdate', true, ['autoUpdate' => false], false];
        yield 'tags order' => ['tags', 'isOrderable', true, ['orderable' => false], false];
        yield 'tags options' => ['tags', 'options', null, ['options' => new Collection(['a', 'b'])], ['a', 'b']];
        yield 'tags accepted values' => ['tags', 'accept', 'options', ['accept' => 'any'], 'any'];
        yield 'text autocomplete' => ['text', 'autocomplete', null, ['autocomplete' => 'name'], 'name'];
        yield 'textarea rows' => ['textarea', 'rows', 5, ['rows' => 3], 3];
        yield 'textarea autocomplete' => ['textarea', 'autocomplete', false, ['autocomplete' => true], true];
        yield 'textarea spellcheck' => ['textarea', 'spellcheck', true, ['spellcheck' => false], false];
        yield 'upload auto-upload' => ['upload', 'autoUpload', false, ['autoUpload' => true], true];
        yield 'upload collection' => ['upload', 'collection', new FileCollection(), ['collection' => $files], $files];
        yield 'multiple uploads' => ['upload', 'isMultiple', false, ['multiple' => true], true];
    }

    public function testAcceptedUploadsCanBeWrittenInAString(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'upload', 'accept' => '.jpg, .png ,']);

        $this->assertInstanceOf(UploadField::class, $field);
        $this->assertSame(['image/jpeg', 'image/png'], $field->acceptMimeTypes());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('stringValueProvider')]
    public function testValuesCanBeConvertedToStrings(string $type, mixed $value, string $expected, array $data = []): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type, 'value' => $value, ...$data]);

        $this->assertSame($expected, (string) $field);
    }

    /**
     * @return iterable<string, array{0: string, 1: mixed, 2: string, 3?: array<string, mixed>}>
     */
    public static function stringValueProvider(): iterable
    {
        yield 'tags' => ['tags', ['news', 2024], 'news, 2024'];
        yield 'date' => ['date', '2026-12-27 10:30:00', '2026-12-27 10:30 AM'];
        yield 'markdown' => ['markdown', '**Bold**', '**Bold**'];
        yield 'date without time' => ['date', '2026-12-27 10:30:00', '2026-12-27', ['time' => false]];
        yield 'empty date' => ['date', null, ''];
        yield 'text' => ['text', 'Text', 'Text'];
        yield 'text: an array' => ['text', ['a'], ''];
        yield 'password' => ['password', 'secret', ''];
        yield 'checkbox' => ['checkbox', true, '✓'];
        yield 'checkbox: not checked' => ['checkbox', false, ''];
        yield 'select' => ['select', 'live', 'Live music', ['options' => ['live' => 'Live music']]];
        yield 'select: an option with an icon' => ['select', 'live', 'Live music', ['options' => ['live' => ['label' => 'Live music', 'icon' => 'bolt']]]];
        yield 'select: a missing option' => ['select', 'talk', '', ['options' => ['live' => 'Live music']]];
        yield 'togglegroup' => ['togglegroup', false, 'No', ['options' => [1 => 'Yes', 0 => 'No']]];
        yield 'togglegroup: no value' => ['togglegroup', null, '', ['options' => [1 => 'Yes', 0 => 'No']]];
        yield 'page' => ['page', '/about/', 'About'];
        yield 'page: a missing one' => ['page', '/missing/', ''];
    }

    #[DataProvider('comparableValueProvider')]
    public function testQueriesCompareValuesOfTheSameType(string $type, mixed $value, mixed $expected): void
    {
        $this->assertSame($expected, App::instance()->getService(FieldFactory::class)->make('field', ['type' => $type])->toComparable($value));
    }

    /**
     * @return iterable<string, array{string, mixed, mixed}>
     */
    public static function comparableValueProvider(): iterable
    {
        yield 'text: a number' => ['text', 2024, '2024'];
        yield 'text: an array' => ['text', ['a'], ''];
        yield 'textarea: a number' => ['textarea', 2024, '2024'];
        yield 'textarea: an array' => ['textarea', ['a'], ''];
        yield 'checkbox: a true value' => ['checkbox', 'yes', true];
        yield 'checkbox: a missing value' => ['checkbox', null, false];
        yield 'tags: a string' => ['tags', 'a, b', ['a', 'b']];
        yield 'date: a string' => ['date', '1970-01-02 00:00:00', 86400 - (int) date('Z', 86400)];
        yield 'color: the same value' => ['color', '#FFFFFF', '#FFFFFF'];
    }

    public function testPasswordsCanBeKeptWhenTheyAreEmpty(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'password', 'ignoreEmpty' => true, 'value' => 'secret']);

        $field->set('value', '');
        $this->assertSame('secret', $field->value());

        $field->set('ignoreEmpty', false);
        $field->set('value', '');
        $this->assertSame('', $field->value());
    }

    public function testDefaultValuesOfPageFieldsCanBePages(): void
    {
        $page = App::instance()->site()->content('pages')->find('/about/');
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'page', 'default' => $page]);

        $this->assertSame($page, $field->toValue());
    }

    private function uploadedFile(int $error): UploadedFile
    {
        return new UploadedFile('field', ['name' => 'photo.jpg', 'full_path' => 'photo.jpg', 'type' => 'image/jpeg', 'tmp_name' => '/tmp/photo.jpg', 'error' => (string) $error, 'size' => '123']);
    }
}
