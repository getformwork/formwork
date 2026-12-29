<?php

namespace Formwork\Tests\Unit\Templates;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Http\Exceptions\ResponseException;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Page;
use Formwork\Schemes\Scheme;
use Formwork\Templates\Template;
use Formwork\Templates\TemplateFactory;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Users\Users;
use Formwork\View\Exceptions\RenderingException;
use Formwork\View\ViewFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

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

    public function testTheVariablesOfTheSiteAreAvailableInEveryTemplate(): void
    {
        $this->assertSame('shared:app,router,site,csrfToken,user', $this->template('shared')->render());
    }

    public function testVariablesPassedToRenderOverrideTheSharedOnes(): void
    {
        $this->assertSame('site:given', $this->template('site')->render(['site' => 'given']));
    }

    public function testTheLoggedInUserIsReadOnlyWhenRendering(): void
    {
        $users = $this->createMock(Users::class);
        $users->expects($this->once())->method('current');
        TestApplication::replaceService(Users::class, $users);

        $template = App::instance()->getService(TemplateFactory::class)->make('page');

        $this->assertSame('Page', $template->title());

        $this->template('plain')->render(['title' => 'x']);
    }

    public function testControllerVariablesOverrideEverythingElse(): void
    {
        $template = $this->template('post');
        $page = $this->page(title: 'Page title');

        $html = $template->render(['page' => $page, 'title' => 'given', 'fromVars' => 'given-var']);

        $this->assertSame('<article>overridden by controller|given-var|controller:Page title</article>' . "\n", $html);
    }

    public function testControllerWithoutReturnValueDoesNotBreakRendering(): void
    {
        $this->assertSame('noreturn:Hello', $this->template('noreturn')->render(['page' => $this->page(), 'title' => 'Hello']));
    }

    public function testControllersCanReturnAFunctionReceivingVariablesAndServices(): void
    {
        $page = $this->page(title: 'About');

        $this->assertSame('function:About|1|' . Config::class . '|default', $this->template('function')->render(['page' => $page]));
        $this->assertSame('function:About|1|' . Config::class . '|given', $this->template('function')->render(['page' => $page, 'suffix' => 'given']));
    }

    public function testControllersCanReturnAnInvokableObject(): void
    {
        $this->assertSame('invokable:invoked:About', $this->template('invokable')->render(['page' => $this->page(title: 'About')]));
    }

    public function testControllersReturningSomethingOtherThanAnArrayAreRejected(): void
    {
        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('The controller of the template "invalid" must return an array of variables or a response, string returned');

        $this->template('invalid')->render(['page' => $this->page()]);
    }

    #[TestWith(['response'])]
    #[TestWith(['functionresponse'])]
    public function testControllersCanReturnAResponse(string $template): void
    {
        $responseException = $this->captureException(ResponseException::class, fn(): string => $this->template($template)->render(['page' => $this->page()]));

        $this->assertSame('/elsewhere/', $responseException->response()->headers()->get('Location'));
    }

    public function testControllersWhichDoNotFindAPageAreReported(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->template('notfound')->render(['page' => $this->page()]);
    }

    public function testControllersCannotOverrideThePage(): void
    {
        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('The controller of the template "pageoverriding" cannot override the following variables: "page"');

        $this->template('pageoverriding')->render(['page' => $this->page()]);
    }

    public function testControllersCannotOverrideTheSharedVariables(): void
    {
        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('The controller of the template "siteoverriding" cannot override the following variables: "site"');

        $this->template('siteoverriding')->render(['page' => $this->page()]);
    }

    public function testControllersAreNotLoadedAgainIfTheirVariablesAreGiven(): void
    {
        $this->assertSame("<article>given||given</article>\n", $this->template('post')->render(['page' => $this->page()], ['title' => 'given', 'fromVars' => '', 'fromController' => 'given']));
        $this->assertSame([], $this->template('plain')->loadController(['page' => $this->page()]));
    }

    private function template(string $name, ?Scheme $scheme = null): Template
    {
        return new Template(
            $name,
            self::PATH,
            $scheme ?? $this->createStub(Scheme::class),
            App::instance(),
            new ViewFactory(['escape' => htmlspecialchars(...)], [], App::instance()),
        );
    }

    private function page(string $title = ''): Page
    {
        return new class ($title) extends Page {
            public function __construct(public string $title) {}
        };
    }
}
