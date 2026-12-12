<?php

namespace Formwork\Tests\Unit\Panel\Views;

use Closure;
use DOMDocument;
use DOMXPath;
use Formwork\Cms\App;
use Formwork\Panel\Sections\PanelSectionCollection;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\View\View;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Renders the sections of the panel views
 */
#[CoversNothing]
final class SectionViewsTest extends TestCase
{
    public function testSectionsRenderTheirViewWithTheirVariables(): void
    {
        $xPath = $this->render(['foo' => ['view' => '@fixtures.content', 'vars' => ['value' => 'bar'], 'class' => 'baz']]);

        $this->assertSame('section baz', $xPath->evaluate('string(//section/@class)'));
        $this->assertSame('section-foo', $xPath->evaluate('string(//section/@id)'));
        $this->assertSame('bar', $xPath->evaluate('string(//section/p[@class="content"])'));
        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//div[@class="section-header"])'), PHP_FLOAT_EPSILON);
    }

    public function testSectionsWithATitleHaveAHeaderAndTheirContentBelow(): void
    {
        $xPath = $this->render(['foo' => ['view' => '@fixtures.content', 'title' => 'Foo']]);

        $this->assertSame('Foo', $xPath->evaluate('string(//section/div[@class="section-header"]/span[@class="caption"])'));
        $this->assertEqualsWithDelta(1.0, $xPath->evaluate('count(//section/div[@class="section-content"]/p)'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//button)'), PHP_FLOAT_EPSILON);
    }

    public function testCollapsibleSectionsHaveAToggleAndCanStartCollapsed(): void
    {
        $xPath = $this->render([
            'foo' => ['view' => '@fixtures.content', 'title' => 'Foo', 'collapsible' => true],
            'bar' => ['view' => '@fixtures.content', 'title' => 'Bar', 'collapsible' => true, 'collapsed' => true],
        ]);

        $this->assertSame('section collapsible', $xPath->evaluate('string(//section[@id="section-foo"]/@class)'));
        $this->assertSame('section collapsible collapsed', $xPath->evaluate('string(//section[@id="section-bar"]/@class)'));
        $this->assertEqualsWithDelta(2.0, $xPath->evaluate('count(//section/div[@class="section-header"]/button[contains(@class, "section-toggle")])'), PHP_FLOAT_EPSILON);
    }

    public function testAttributesOverrideTheDefaultOnes(): void
    {
        $xPath = $this->render(['foo' => ['view' => '@fixtures.content', 'attributes' => ['id' => 'bar', 'hidden' => true, 'data-baz' => false]]]);

        $this->assertSame('bar', $xPath->evaluate('string(//section/@id)'));
        $this->assertEqualsWithDelta(1.0, $xPath->evaluate('count(//section[@hidden])'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//section[@data-baz])'), PHP_FLOAT_EPSILON);
    }

    public function testUnwrappedSectionsRenderOnlyTheirView(): void
    {
        $xPath = $this->render(['foo' => ['view' => '@fixtures.content', 'title' => 'Foo', 'wrap' => false]]);

        $this->assertEqualsWithDelta(0.0, $xPath->evaluate('count(//section)'), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, $xPath->evaluate('count(/html/body/p[@class="content"])'), PHP_FLOAT_EPSILON);
    }

    public function testConsecutiveSectionsNarrowerThanTheRowShareARow(): void
    {
        $xPath = $this->render([
            'first'  => ['view' => '@fixtures.content', 'width' => '1-3'],
            'second' => ['view' => '@fixtures.content', 'width' => '2-3'],
            'third'  => ['view' => '@fixtures.content'],
            'fourth' => ['view' => '@fixtures.content', 'width' => '1-2'],
        ]);

        $this->assertEqualsWithDelta(2.0, $xPath->evaluate('count(/html/body/div[@class="row"])'), PHP_FLOAT_EPSILON);
        $this->assertSame('col-md-1-3', $xPath->evaluate('string(/html/body/div[@class="row"][1]/div[1]/@class)'));
        $this->assertSame('section-second', $xPath->evaluate('string(/html/body/div[@class="row"][1]/div[@class="col-md-2-3"]/section/@id)'));
        $this->assertSame('section-third', $xPath->evaluate('string(/html/body/section/@id)'));
        $this->assertSame('section-fourth', $xPath->evaluate('string(/html/body/div[@class="row"][2]/div[@class="col-md-1-2"]/section/@id)'));
    }

    /**
     * Render the given sections in the `foo.index` group
     *
     * @param array<string, array<string, mixed>> $sections
     */
    private function render(array $sections): DOMXPath
    {
        $panel = new class (PanelSectionCollection::fromArray($sections)) {
            public function __construct(private PanelSectionCollection $panelSectionCollection) {}

            /**
             * @param array<string, mixed> $context
             */
            public function sections(string $group, array $context = []): PanelSectionCollection
            {
                return $group === 'foo.index' ? $this->panelSectionCollection->resolve(fn(Closure $closure) => $closure())->available(fn(string $permission) => true) : new PanelSectionCollection();
            }
        };

        $app = App::instance();

        $view = new View('@panel._sections', ['panel' => $panel, 'group' => 'foo.index'], ['panel' => TestInstallation::rootPath() . '/panel/views', 'fixtures' => __DIR__ . '/Fixtures'], [
            ...(require TestInstallation::systemPath() . '/config/views/methods.php')($app),
            'translate' => static fn(string $key): string => $key,
            'icon'      => static fn(string $icon): string => '',
        ]);

        $domDocument = new DOMDocument();
        $domDocument->loadHTML('<!DOCTYPE html><html><body>' . $view->render() . '</body></html>', LIBXML_NOERROR);

        return new DOMXPath($domDocument);
    }
}
