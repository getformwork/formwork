<?php

namespace Formwork\Tests\Unit\View;

use Closure;
use Formwork\App;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\BuildsPages;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use Formwork\View\View;
use Formwork\View\ViewFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;

#[CoversClass(ViewFactory::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class ViewFactoryTest extends TestCase
{
    use BuildsPages;

    private const string VIEWS = __DIR__ . '/Fixtures/views';

    private const string OTHER = __DIR__ . '/Fixtures/other';

    public function testViewsAreCreatedFromTheResolutionPaths(): void
    {
        $view = $this->factory()->make('plain', ['name' => 'World']);

        $this->assertInstanceOf(View::class, $view);
        $this->assertSame('Hello World', $view->render());
    }

    public function testViewsShareTheApplication(): void
    {
        $this->assertSame(App::instance(), $this->factoryVars($this->factory()->make('empty')));
    }

    public function testSharedVariablesCanBeOverridden(): void
    {
        $factory = $this->factory();

        $this->assertSame('overridden', $this->factoryVars($factory->make('empty', ['app' => 'overridden'])));
    }

    public function testMethodsOfTheFactoryAreAvailableToTheViews(): void
    {
        $this->assertSame('Hello &lt;b&gt;', $this->factory()->make('plain', ['name' => '<b>'])->render());
    }

    public function testTheMarkdownMethodUsesTheCachedImagesLikeTheFields(): void
    {
        $page = $this->pagesFromFiles(['photos/page.md' => "---\ntitle: Photos\n---\n"])->find('/photos') ?? $this->fail();
        FileSystem::copyFile(__DIR__ . '/../Images/Fixtures/image.png', $page->path() . 'photo.png');

        $app = App::instance();
        $app->site()->setCurrentPage($page);

        /** @var array{markdown: Closure(string): string} */
        $methods = (require $app->config()->getString('system.views.methods.system'))($app);

        $this->assertMatchesRegularExpression('~/assets/images/[a-f0-9]{32}/photo\.png"~', $methods['markdown']('![](photo.png)'));
    }

    public function testMethodsPassedToMakeOverrideFactoryMethods(): void
    {
        $view = $this->factory()->make('plain', ['name' => '<b>'], methods: ['escape' => strtoupper(...)]);

        $this->assertSame('Hello <B>', $view->render());
    }

    public function testMethodsCanBeAddedLater(): void
    {
        $factory = $this->factory();
        $factory->setMethods(['upper' => strtoupper(...)]);

        $this->assertSame('ABC', $factory->make('echo-method', ['text' => 'abc'])->render());
        $this->assertSame('Hello &lt;b&gt;', $factory->make('plain', ['name' => '<b>'])->render());
    }

    public function testASingleClosureWithoutANameLeavesTheMethodsUnchanged(): void
    {
        $factory = $this->factory();
        $factory->setMethods(static fn(): string => 'ignored');

        $this->assertSame('Hello World', $factory->make('plain', ['name' => 'World'])->render());
    }

    public function testResolutionPathsCanBeOverriddenPerView(): void
    {
        $view = $this->factory()->make('foreign', ['v' => 'x'], self::OTHER);

        $this->assertSame('foreign x', $view->render());
    }

    public function testResolutionPathsCanBeAddedLater(): void
    {
        $factory = $this->factory();
        $factory->setResolutionPaths(['other' => self::OTHER]);

        $this->assertSame('foreign y', $factory->make('@other.foreign', ['v' => 'y'])->render());
        $this->assertSame('Hello World', $factory->make('plain', ['name' => 'World'])->render());
    }

    private function factory(): ViewFactory
    {
        return new ViewFactory(['escape' => Str::escape(...)], ['' => self::VIEWS], App::instance());
    }

    private function factoryVars(View $view): mixed
    {
        $reflectionProperty = new ReflectionProperty(View::class, 'vars');

        return $reflectionProperty->getValue($view)['app'];
    }
}
