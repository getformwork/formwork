<?php

namespace Formwork\Tests\Unit\Panel\Views;

use DOMDocument;
use DOMXPath;
use Formwork\Cms\App;
use Formwork\Panel\Actions\ActionItemCollection;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\View\View;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Renders the actions of the panel and the header that shows them
 */
#[CoversNothing]
final class ActionViewsTest extends TestCase
{
    public function testButtonsHaveTheirAttributesAndIconOnlyButtonsTheLabelAsTitle(): void
    {
        $xPath = $this->render(['foo' => ['label' => 'Foo', 'icon' => 'bar', 'iconOnly' => true, 'modal' => 'fooModal', 'modalAction' => '/foo/', 'data' => ['key' => 'value']]]);

        $this->assertSame('button', $xPath->evaluate('string(//button/@type)'));
        $this->assertSame('button button-link', $xPath->evaluate('string(//button/@class)'));
        $this->assertSame('Foo', $xPath->evaluate('string(//button/@title)'));
        $this->assertSame('fooModal', $xPath->evaluate('string(//button/@data-modal)'));
        $this->assertSame('/foo/', $xPath->evaluate('string(//button/@data-modal-action)'));
        $this->assertSame('value', $xPath->evaluate('string(//button/@data-key)'));
        $this->assertSame('', trim($xPath->evaluate('string(//button)')));
    }

    public function testSubmitButtonsHaveTheirFormAttributes(): void
    {
        $xPath = $this->render(['foo' => ['label' => 'Foo', 'variant' => 'accent', 'submit' => true, 'formAction' => '?foo', 'target' => 'foo-target']]);

        $this->assertSame('submit', $xPath->evaluate('string(//button/@type)'));
        $this->assertSame('button button-accent', $xPath->evaluate('string(//button/@class)'));
        $this->assertSame('?foo', $xPath->evaluate('string(//button/@formaction)'));
        $this->assertSame('foo-target', $xPath->evaluate('string(//button/@formtarget)'));
        $this->assertSame('Foo', trim($xPath->evaluate('string(//button)')));
    }

    public function testDisabledLinksHaveNoUri(): void
    {
        $xPath = $this->render(['foo' => ['label' => 'Foo', 'uri' => '/foo/', 'disabled' => true], 'bar' => ['label' => 'Bar', 'uri' => '/bar/']]);

        $this->assertEqualsWithDelta(2.0, $xPath->evaluate('count(//a[@role="button"])'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//a[contains(@class, "disabled")]/@href)'), PHP_FLOAT_EPSILON);
        $this->assertSame('/bar/', $xPath->evaluate('string(//a[not(contains(@class, "disabled"))]/@href)'));
    }

    public function testDropdownsOpenTheirMenuWithSeparators(): void
    {
        $xPath = $this->render(['foo' => ['type' => 'dropdown', 'label' => 'Foo', 'children' => [
            'first'     => ['label' => 'First', 'uri' => '/first/'],
            'separator' => ['type' => 'separator'],
            'second'    => ['label' => 'Second', 'command' => 'second'],
        ]]]);

        $menu = $xPath->evaluate('string(//button[contains(@class, "dropdown-button")]/@data-dropdown)');

        $this->assertSame('dropdown-foo-header-foo', $menu);
        $this->assertEqualsWithDelta(1.0, $xPath->evaluate("count(//div[@class=\"dropdown-menu\" and @id=\"{$menu}\"])"), PHP_FLOAT_EPSILON);
        $this->assertSame('/first/', $xPath->evaluate('string(//a[@class="dropdown-item"]/@href)'));
        $this->assertEqualsWithDelta(1.0, $xPath->evaluate('count(//hr[@class="dropdown-separator"])'), PHP_FLOAT_EPSILON);
        $this->assertSame('second', $xPath->evaluate('string(//button[@class="dropdown-item"]/@data-command)'));
    }

    public function testDropdownsOfEachInstanceHaveTheirOwnMenu(): void
    {
        $xPath = $this->renderActions(['foo' => ['type' => 'dropdown', 'label' => 'Foo', 'children' => ['first' => ['label' => 'First']]]], 'bar');

        $this->assertSame('dropdown-foo-header-foo-bar', $xPath->evaluate('string(//button[contains(@class, "dropdown-button")]/@data-dropdown)'));
        $this->assertEqualsWithDelta(1.0, $xPath->evaluate('count(//div[@id="dropdown-foo-header-foo-bar"])'), PHP_FLOAT_EPSILON);
    }

    public function testGroupsShowTheirActionNextToTheMenuButton(): void
    {
        $xPath = $this->render(['foo' => ['type' => 'group', 'label' => 'Foo', 'variant' => 'accent', 'submit' => true, 'children' => [
            'first' => ['label' => 'First', 'submit' => true, 'formAction' => '?first'],
        ]]]);

        $this->assertSame('Foo', trim($xPath->evaluate('string(//div[@class="button-group"]/button[@type="submit"])')));
        $this->assertEqualsWithDelta(1.0, $xPath->evaluate('count(//div[@class="button-group"]/button[contains(@class, "dropdown-button")])'), PHP_FLOAT_EPSILON);
        $this->assertSame('?first', $xPath->evaluate('string(//div[@class="dropdown-menu"]/button/@formaction)'));
    }

    public function testGroupsWithoutOtherActionsHaveNoMenu(): void
    {
        $xPath = $this->render(['foo' => ['type' => 'group', 'label' => 'Foo']]);

        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//*[contains(@class, "dropdown-button")])'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//*[@class="dropdown-menu"])'), PHP_FLOAT_EPSILON);
    }

    public function testToolbarsAddTheirClassToEachAction(): void
    {
        $xPath = $this->renderView('@panel._actions', [
            'foo' => ['label' => 'Foo'],
            'bar' => ['type' => 'dropdown', 'label' => 'Bar', 'children' => ['first' => ['label' => 'First']]],
            'baz' => ['type' => 'group', 'label' => 'Baz', 'command' => 'baz', 'children' => ['second' => ['label' => 'Second']]],
        ], ['group' => 'foo.header', 'itemClass' => 'mb-4']);

        $this->assertSame('button button-link mb-4', $xPath->evaluate('string(/html/body/button/@class)'));
        $this->assertSame('dropdown mb-4', $xPath->evaluate('string((/html/body/div)[1]/@class)'));
        $this->assertSame('dropdown mb-4', $xPath->evaluate('string((/html/body/div)[2]/@class)'));
        $this->assertSame('button button-link', $xPath->evaluate('string(//button[@data-command="baz"]/@class)'));
        $this->assertSame('dropdown-item', $xPath->evaluate('string(//div[@class="dropdown-menu"]/button/@class)'));
    }

    public function testHeaderActionsIgnoreTheVariablesOfTheViewTheyAreIn(): void
    {
        $xPath = $this->render(['foo' => ['type' => 'dropdown', 'label' => 'Foo', 'children' => ['first' => ['label' => 'First']]]], ['instance' => 'bar', 'itemClass' => 'baz']);

        $this->assertSame('dropdown-foo-header-foo', $xPath->evaluate('string(//button[contains(@class, "dropdown-button")]/@data-dropdown)'));
        $this->assertSame('dropdown mb-0', $xPath->evaluate('string(//div[contains(@class, "dropdown")][1]/@class)'));
    }

    public function testHostileValuesCannotInjectMarkup(): void
    {
        $hostile = '"><script>alert(1)</script><img src=x onerror=alert(2)>';

        $xPath = $this->render(['foo' => ['label' => $hostile, 'badge' => $hostile, 'modalAction' => $hostile, 'data' => ['key' => $hostile]]], ['title' => $hostile]);

        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//script)'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//img)'), PHP_FLOAT_EPSILON);
    }

    public function testHeaderShowsItsTitleBadgeAndActions(): void
    {
        $xPath = $this->render(['foo' => ['label' => 'Foo']], ['title' => 'Title', 'badge' => 3]);

        $this->assertSame('Title 3', trim(preg_replace('/\s+/', ' ', $xPath->evaluate('string(//div[@class="header-title"])')) ?? ''));
        $this->assertSame('Foo', trim($xPath->evaluate('string(//div[@class="header"]/div/button)')));
    }

    public function testHeaderCanShowACustomHeading(): void
    {
        $xPath = $this->render([], ['heading' => '<div class="custom">Heading</div>']);

        $this->assertEqualsWithDelta(1.0, $xPath->evaluate('count(//div[@class="header"]/div[@class="custom"])'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//div[@class="header-title"])'), PHP_FLOAT_EPSILON);
    }

    /**
     * Render the header with the given actions in the `foo.header` group
     *
     * @param array<string, array<string, mixed>> $actions
     * @param array<string, mixed>                $vars
     */
    private function render(array $actions, array $vars = []): DOMXPath
    {
        return $this->renderView('@panel._header', $actions, ['icon' => 'foo', 'title' => 'Foo', 'actions' => 'foo.header', ...$vars]);
    }

    /**
     * Render the given actions in the `foo.header` group, as an instance like a row
     *
     * @param array<string, array<string, mixed>> $actions
     */
    private function renderActions(array $actions, string $instance): DOMXPath
    {
        return $this->renderView('@panel._actions', $actions, ['group' => 'foo.header', 'context' => [], 'instance' => $instance]);
    }

    /**
     * @param array<string, array<string, mixed>> $actions
     * @param array<string, mixed>                $vars
     */
    private function renderView(string $name, array $actions, array $vars): DOMXPath
    {
        $panel = new class (ActionItemCollection::fromArray($actions)) {
            public function __construct(private ActionItemCollection $actionItemCollection) {}

            /**
             * @param array<string, mixed> $context
             */
            public function actions(string $group, array $context = []): ActionItemCollection
            {
                return $group === 'foo.header' ? $this->actionItemCollection->available(fn(string $permission) => true) : new ActionItemCollection();
            }
        };

        $app = App::instance();

        $view = new View($name, ['panel' => $panel, ...$vars], ['panel' => TestInstallation::rootPath() . '/panel/views'], [
            ...(require TestInstallation::systemPath() . '/config/views/methods.php')($app),
            'translate' => static fn(string $key): string => $key,
            'icon'      => static fn(string $icon): string => '',
        ]);

        $domDocument = new DOMDocument();
        $domDocument->loadHTML('<!DOCTYPE html><html><body>' . $view->render() . '</body></html>', LIBXML_NOERROR);

        return new DOMXPath($domDocument);
    }
}
