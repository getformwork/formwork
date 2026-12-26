<?php

namespace Formwork\Tests\Unit\Templates;

use Formwork\App;
use Formwork\Pages\Page;
use Formwork\Schemes\Scheme;
use Formwork\Site;
use Formwork\Templates\Template;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\View\Exceptions\RenderingException;
use Formwork\View\ViewFactory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Template::class)]
#[UsesApplication]
final class TemplateTest extends TestCase
{
    private const string PATH = __DIR__ . '/Fixtures/templates';

    public function testTemplatesExposeTheirNameAndTitle(): void
    {
        $scheme = $this->createStub(Scheme::class);
        $scheme->method('title')->willReturn('Post');
        $template = $this->template('post', scheme: $scheme);

        $this->assertSame('post', $template->name());
        $this->assertSame('post', (string) $template);
        $this->assertSame(self::PATH, $template->path());
        $this->assertSame($scheme, $template->scheme());
        $this->assertSame('Post', $template->title());
    }

    public function testTemplatesCanBeRenderedWithoutAPage(): void
    {
        $this->assertSame('plain:x', $this->template('plain')->render(['title' => 'x']));
    }

    public function testTemplateIsRenderedWithTheGivenVariables(): void
    {
        $template = $this->template('plain');

        $this->assertSame('plain:Hello', $template->render(['page' => $this->page(), 'title' => 'Hello']));
    }

    public function testVariablesPassedToRenderOverrideTheTemplateOnes(): void
    {
        $template = $this->template('plain', ['title' => 'from template']);

        $this->assertSame('plain:from render', $template->render(['page' => $this->page(), 'title' => 'from render']));
    }

    public function testTemplateVariablesAreAvailableWithoutBeingPassedToRender(): void
    {
        $template = $this->template('plain', ['title' => 'from template']);

        $this->assertSame('plain:from template', $template->render(['page' => $this->page()]));
    }

    public function testControllerVariablesOverrideEverythingElse(): void
    {
        $template = $this->template('post', ['fromVars' => 'template-var']);
        $page = $this->page(title: 'Page title');

        $html = $template->render(['page' => $page, 'title' => 'given']);

        $this->assertSame('<article>overridden by controller|template-var|controller:Page title</article>' . "\n", $html);
    }

    public function testControllerWithoutReturnValueDoesNotBreakRendering(): void
    {
        $this->assertSame('noreturn:Hello', $this->template('noreturn')->render(['page' => $this->page(), 'title' => 'Hello']));
    }

    public function testControllersReturningSomethingOtherThanAnArrayAreRejected(): void
    {
        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('The controller of the template "invalid" must return an array of variables, string returned');

        $this->template('invalid')->render(['page' => $this->page()]);
    }

    public function testControllersCannotOverrideThePage(): void
    {
        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('The controller of the template "pageoverriding" cannot override the following variables: "page"');

        $this->template('pageoverriding')->render(['page' => $this->page()]);
    }

    public function testControllersCannotOverrideTheTemplateVariables(): void
    {
        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('The controller of the template "siteoverriding" cannot override the following variables: "site"');

        $this->template('siteoverriding', ['site' => $this->createStub(Site::class)])->render(['page' => $this->page()]);
    }

    public function testControllerChangingTheCurrentPageDelegatesToTheNewCurrentPage(): void
    {
        $newCurrent = $this->createStub(Page::class);
        $newCurrent->method('render')->willReturn('rendered by the new current page');
        App::instance()->setCurrentPage($newCurrent);

        $page = $this->page(current: true);

        $this->assertSame('rendered by the new current page', $this->template('redirecting')->render(['page' => $page]));
    }

    public function testControllersKeepingOnChangingTheCurrentPageAreReported(): void
    {
        $page = $this->createStub(Page::class);
        $page->method('render')->willReturnCallback(fn(): string => $this->template('redirecting')->render(['page' => $this->page(current: true)]));
        App::instance()->setCurrentPage($page);

        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('The current page is changed too many times');

        $page->render();
    }

    public function testControllerRemovingTheCurrentPageIsReported(): void
    {
        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('Invalid current page');

        $this->template('redirecting')->render(['page' => $this->page(current: true)]);
    }

    public function testNonCurrentPagesAreNotRedirected(): void
    {
        $page = $this->page(current: false);

        $this->assertSame('plain:x', $this->template('plain')->render(['page' => $page, 'title' => 'x']));
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function template(string $name, array $vars = [], ?Scheme $scheme = null): Template
    {
        return new Template(
            $name,
            $vars,
            self::PATH,
            [],
            $scheme ?? $this->createStub(Scheme::class),
            App::instance(),
            new ViewFactory(['escape' => htmlspecialchars(...)], [], App::instance()),
        );
    }

    private function page(bool $current = false, string $title = ''): Page
    {
        return new class ($current, $title) extends Page {
            private int $calls = 0;

            public function __construct(private bool $current, public string $title) {}

            public function isCurrent(): bool
            {
                // The controller of the "redirecting" template calls changeCurrent()
                return $this->current && $this->calls === 0;
            }

            public function changeCurrent(): void
            {
                ++$this->calls;
            }
        };
    }
}
