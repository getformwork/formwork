<?php

namespace Formwork\Tests\Unit\Panel\Views;

use DOMDocument;
use DOMXPath;
use Formwork\App;
use Formwork\Fields\FieldFactory;
use Formwork\Panel\Panel;
use Formwork\Schemes\SchemeFactory;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Tests\UsesApplication;
use Formwork\View\View;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * Renders the panel field views with hostile data to ensure dynamic values are escaped
 */
#[CoversNothing]
#[UsesApplication]
final class FieldViewsTest extends TestCase
{
    private const string HOSTILE = '"><script>alert(1)</script><img src=x onerror=alert(2)>\' onfocus=\'alert(3)';

    private App $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = App::instance();

        // `FieldFactory` is registered lazily by the schemes service loader
        $this->app->getService(Schemes::class);
    }

    /**
     * @param array{options?: array<int|string, string>, translate?: list<string>} $config
     */
    #[DataProvider('fieldTypeProvider')]
    public function testHostileValuesCannotInjectMarkup(string $type, array $config): void
    {
        $document = $this->document($this->render($type, [
            'label'       => self::HOSTILE,
            'suggestion'  => self::HOSTILE,
            'placeholder' => self::HOSTILE,
            ...$config,
        ], self::HOSTILE));

        $domxPath = new DOMXPath($document);

        $this->assertEqualsWithDelta(0.0, $domxPath->evaluate('count(//script[normalize-space() != ""])'), PHP_FLOAT_EPSILON, 'Inline script injected');
        $this->assertEqualsWithDelta(0.0, $domxPath->evaluate('count(//img)'), PHP_FLOAT_EPSILON, 'Image injected');
        $this->assertEqualsWithDelta(0.0, $domxPath->evaluate('count(//@*[starts-with(name(), "on")])'), PHP_FLOAT_EPSILON, 'Event handler injected');
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function fieldTypeProvider(): iterable
    {
        yield 'text' => ['text', []];
        yield 'textarea' => ['textarea', []];
        yield 'email' => ['email', []];
        yield 'password' => ['password', []];
        yield 'slug' => ['slug', []];
        yield 'tags' => ['tags', ['options' => [self::HOSTILE, 'plain']]];
        yield 'tags with option keys' => ['tags', ['options' => [self::HOSTILE => self::HOSTILE], 'translate' => []]];
        yield 'select' => ['select', ['options' => [self::HOSTILE => self::HOSTILE, 'plain' => 'Plain'], 'translate' => []]];
    }

    public function testFieldsAreRenderedInTheSectionsOfTheirLayout(): void
    {
        $scheme = $this->app->getService(SchemeFactory::class)->make('demo', [
            'title'  => 'Demo',
            'fields' => ['first' => ['type' => 'text'], 'second' => ['type' => 'text']],
            'layout' => ['type' => 'sections', 'sections' => ['main' => ['fields' => ['first']]]],
        ]);

        $domxPath = new DOMXPath($this->document($this->renderView('@panel.fields', ['fields' => $scheme->fields()])));

        $this->assertEqualsWithDelta(1.0, $domxPath->evaluate('count(//section//input[@name="first"])'), PHP_FLOAT_EPSILON);
    }

    public function testLayoutsCanNameFieldsWhoseTypeDoesNotExist(): void
    {
        $scheme = $this->app->getService(SchemeFactory::class)->make('demo', [
            'title'  => 'Demo',
            'fields' => ['first' => ['type' => 'gallery'], 'second' => ['type' => 'text']],
            'layout' => ['sections' => ['main' => ['fields' => ['first', 'second']]]],
        ]);

        $domxPath = new DOMXPath($this->document($this->renderView('@panel.fields', ['fields' => $scheme->fields()])));

        $this->assertEqualsWithDelta(1.0, $domxPath->evaluate('count(//section//input)'), PHP_FLOAT_EPSILON);
    }

    public function testTextValueIsRenderedAsAnAttributeValue(): void
    {
        $document = $this->document($this->render('text', [], self::HOSTILE));

        $this->assertSame(self::HOSTILE, new DOMXPath($document)->evaluate('string(//input/@value)'));
    }

    public function testTagsAreRenderedAsACommaSeparatedValue(): void
    {
        $document = $this->document($this->render('tags', [], ['first', self::HOSTILE]));

        $this->assertSame('first, ' . self::HOSTILE, new DOMXPath($document)->evaluate('string(//input/@value)'));
    }

    public function testTagOptionsAreRenderedAsEscapedJson(): void
    {
        $document = $this->document($this->render('tags', ['options' => ['plain', self::HOSTILE]], []));

        $options = new DOMXPath($document)->evaluate('string(//input/@data-options)');

        $this->assertSame(['plain', self::HOSTILE], json_decode((string) $options, true));
    }

    public function testTextareaValueIsRenderedAsText(): void
    {
        $document = $this->document($this->render('textarea', [], self::HOSTILE));

        $this->assertSame(self::HOSTILE, new DOMXPath($document)->evaluate('string(//textarea)'));
    }

    public function testLabelIsRenderedAsText(): void
    {
        $document = $this->document($this->render('text', ['label' => self::HOSTILE], ''));

        $this->assertSame(self::HOSTILE . ':', new DOMXPath($document)->evaluate('string(//label)'));
    }

    public function testSelectOptionLabelsAreRenderedAsText(): void
    {
        $document = $this->document($this->render('select', ['options' => ['a' => self::HOSTILE], 'translate' => []], 'a'));

        $domxPath = new DOMXPath($document);

        $this->assertSame(self::HOSTILE, $domxPath->evaluate('string(//option)'));
        $this->assertSame('a', $domxPath->evaluate('string(//option/@value)'));
    }

    public function testSelectOptionsCanHaveIcons(): void
    {
        $document = $this->document($this->render('select', ['options' => [
            'plain' => 'Plain',
            'icon'  => ['label' => self::HOSTILE, 'icon' => self::HOSTILE],
        ], 'translate' => []], 'icon'));

        $domxPath = new DOMXPath($document);

        $this->assertSame('Plain', $domxPath->evaluate('string(//option[@value="plain"])'));
        $this->assertSame(self::HOSTILE, $domxPath->evaluate('string(//option[@value="icon"])'));

        $this->assertSame(self::HOSTILE, $domxPath->evaluate('string(//option[@value="icon"]/@data-icon)'));
        $this->assertTrue($domxPath->evaluate('not(//option[@value="plain"]/@data-icon)'));
        $this->assertTrue($domxPath->evaluate('boolean(//option[@value="icon"]/@selected)'));
    }

    public function testTogglegroupOptionsCanHaveIcons(): void
    {
        $document = $this->document($this->render('togglegroup', ['options' => [
            'plain'   => 'Plain',
            'icon'    => ['label' => self::HOSTILE, 'icon' => 'check'],
            'no-icon' => ['label' => 'No icon'],
        ], 'translate' => []], 'icon'));

        $domxPath = new DOMXPath($document);

        $this->assertSame('Plain', $domxPath->evaluate('string(//input[@value="plain"]/following-sibling::span)'));
        $this->assertSame(self::HOSTILE, $domxPath->evaluate('string(//input[@value="icon"]/following-sibling::span)'));
        $this->assertSame('No icon', $domxPath->evaluate('string(//input[@value="no-icon"]/following-sibling::span)'));

        $this->assertSame('check', $domxPath->evaluate('string(//input[@value="icon"]/following-sibling::span//svg/@data-icon)'));
        $this->assertEqualsWithDelta(1.0, $domxPath->evaluate('count(//svg)'), PHP_FLOAT_EPSILON);
    }

    public function testTogglegroupLabelsCanBeHidden(): void
    {
        $options = [
            'plain'   => 'Plain',
            'icon'    => ['label' => self::HOSTILE, 'icon' => 'check'],
            'no-icon' => ['label' => 'No icon'],
        ];

        $document = $this->document($this->render('togglegroup', ['options' => $options, 'showLabels' => false, 'translate' => []], 'icon'));

        $domxPath = new DOMXPath($document);

        // The label is not displayed, but it is still available as accessible name and tooltip
        $this->assertSame('', $domxPath->evaluate('string(//input[@value="icon"]/following-sibling::span)'));
        $this->assertSame(self::HOSTILE, $domxPath->evaluate('string(//input[@value="icon"]/@aria-label)'));
        $this->assertSame(self::HOSTILE, $domxPath->evaluate('string(//input[@value="icon"]/following-sibling::span/@title)'));
        $this->assertSame('check', $domxPath->evaluate('string(//input[@value="icon"]/following-sibling::span/svg/@data-icon)'));

        // Options without an icon keep their label
        $this->assertSame('Plain', $domxPath->evaluate('string(//input[@value="plain"]/following-sibling::span)'));
        $this->assertSame('No icon', $domxPath->evaluate('string(//input[@value="no-icon"]/following-sibling::span)'));
        $this->assertEqualsWithDelta(1.0, $domxPath->evaluate('count(//input[@aria-label])'), PHP_FLOAT_EPSILON);
    }

    public function testTogglegroupLabelsAreShownByDefault(): void
    {
        $document = $this->document($this->render('togglegroup', ['options' => ['icon' => ['label' => 'Icon', 'icon' => 'check']], 'translate' => []], 'icon'));

        $domxPath = new DOMXPath($document);

        $this->assertSame('Icon', $domxPath->evaluate('string(//input/following-sibling::span)'));
        $this->assertTrue($domxPath->evaluate('not(//input/@aria-label) and not(//span/@title)'));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('autofocusProvider')]
    public function testOnlyOneElementHasAutofocus(string $type, array $config, mixed $value, string $expected): void
    {
        $domxPath = new DOMXPath($this->document($this->render($type, ['autofocus' => true, ...$config], $value)));

        $this->assertEqualsWithDelta(1.0, $domxPath->evaluate('count(//*[@autofocus])'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, $domxPath->evaluate("count({$expected}[@autofocus])"), PHP_FLOAT_EPSILON);

        $domxPath = new DOMXPath($this->document($this->render($type, $config, $value)));

        $this->assertEqualsWithDelta(0.0, $domxPath->evaluate('count(//*[@autofocus])'), PHP_FLOAT_EPSILON);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, mixed, string}>
     */
    public static function autofocusProvider(): iterable
    {
        $options = ['options' => ['a' => 'A', 'b' => 'B'], 'translate' => []];

        yield 'checkbox' => ['checkbox', [], false, '//input'];
        yield 'color' => ['color', [], '#ffffff', '//input'];
        yield 'date' => ['date', [], '', '//input'];
        yield 'duration' => ['duration', [], 60, '//input'];
        yield 'email' => ['email', [], '', '//input'];
        yield 'number' => ['number', [], 1, '//input'];
        yield 'password' => ['password', [], '', '//input'];
        yield 'range' => ['range', [], 1, '//input'];
        yield 'select' => ['select', $options, 'b', '//select'];
        yield 'slug' => ['slug', [], '', '//input'];
        yield 'tags' => ['tags', [], [], '//input'];
        yield 'template' => ['template', [], 'default', '//select'];
        yield 'text' => ['text', [], '', '//input'];
        yield 'textarea' => ['textarea', [], '', '//textarea'];
        yield 'togglegroup, checked option' => ['togglegroup', $options, 'b', '//input[@value="b"]'];
        yield 'togglegroup, boolean value' => ['togglegroup', ['options' => [1 => 'Yes', 0 => 'No'], 'translate' => []], false, '//input[@value="0"]'];
        yield 'togglegroup, empty value' => ['togglegroup', $options, '', '//input[@value="a"]'];
        yield 'togglegroup, no checked option' => ['togglegroup', $options, null, '//input[@value="a"]'];
        yield 'upload' => ['upload', [], null, '//label[@tabindex="0"]'];
        yield 'array' => ['array', [], ['x', 'y'], '//input[@value="x"]'];
        yield 'empty array' => ['array', [], [], '//input'];
        yield 'associative array' => ['array', ['associative' => true], ['k' => 'x', 'l' => 'y'], '//input[@value="k"]'];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function render(string $type, array $config, mixed $value): string
    {
        $field = $this->app->getService(FieldFactory::class)->make('field', ['type' => $type, ...$config]);
        $field->set('value', $value);

        return $this->renderView($field->view() ?? "@panel.fields.{$field->type()}", ['field' => $field]);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderView(string $name, array $vars): string
    {
        $panel = new ReflectionClass(Panel::class)->newInstanceWithoutConstructor();

        $methods = [
            ...(require TestInstallation::systemPath() . '/config/views/methods.php')($this->app),
            ...(require TestInstallation::systemPath() . '/panel/config/views/methods.php')($this->app, $panel),
            // Icons are loaded from the panel assets, which are not needed here
            'icon' => static fn(string $icon): string => '<svg data-icon="' . $icon . '"></svg>',
            // The translations of the panel are not loaded
            'translate' => static fn(string $key): string => $key,
        ];

        $view = new View(
            $name,
            [...$vars, 'app' => $this->app, 'site' => $this->app->site()],
            ['' => $this->app->rootPath() . '/site/templates', 'panel' => TestInstallation::systemPath() . '/panel/views'],
            $methods,
        );

        return $view->render();
    }

    private function document(string $html): DOMDocument
    {
        $domDocument = new DOMDocument();
        $domDocument->loadHTML('<!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);

        return $domDocument;
    }
}
