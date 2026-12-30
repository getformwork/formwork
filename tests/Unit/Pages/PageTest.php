<?php

namespace Formwork\Tests\Unit\Pages;

use BadMethodCallException;
use Closure;
use Formwork\App;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Http\Request;
use Formwork\Http\ResponseStatus;
use Formwork\Languages\Languages;
use Formwork\Metadata\Metadata;
use Formwork\Metadata\MetadataCollection;
use Formwork\Pages\Events\PageAfterDeleteEvent;
use Formwork\Pages\Events\PageAfterDuplicateEvent;
use Formwork\Pages\Events\PageAfterSaveEvent;
use Formwork\Pages\Events\PageBeforeDeleteEvent;
use Formwork\Pages\Events\PageBeforeDuplicateEvent;
use Formwork\Pages\Events\PageBeforeSaveEvent;
use Formwork\Pages\Events\PageLoadedEvent;
use Formwork\Pages\Events\PageRenderEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Page;
use Formwork\Pages\Pages;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Pages\Store\ContentFile;
use Formwork\Pages\Store\PagesStore;
use Formwork\Schemes\SchemeFactory;
use Formwork\Templates\Template;
use Formwork\Templates\Templates;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\Fixtures\PageStatusFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\View\Exceptions\RenderingException;
use Formwork\View\ViewFactory;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use RuntimeException;
use Throwable;
use TypeError;
use UnexpectedValueException;

#[CoversClass(Page::class)]
#[CoversClass(ContentFile::class)]
#[CoversClass(Pages::class)]
#[CoversClass(PagesStore::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageTest extends TestCase
{
    use BuildsPages;

    private App $app;

    private Pages $pages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = App::instance();
        $this->pages = $this->pagesFromFixture();
    }

    public function testLoadsFixturePageAndExposesCoreProperties(): void
    {
        $page = $this->fixturePage('/about');

        $this->assertSame('page', $page->getModelIdentifier());
        $this->assertSame('about', $page->slug());
        $this->assertSame('/about/', $page->route());
        $this->assertStringEndsWith('/about/', $page->uri('', false));
        $this->assertStringEndsWith('/about/', (string) $page->path());
        $this->assertSame('/about/', $page->relativePath());
        $this->assertSame('page.md', basename((string) $page->contentFile()?->path()));
        $this->assertNull($page->num());
        $this->assertSame(1, $page->level());
        $this->assertSame($page->title(), (string) $page);
        $this->assertSame($page, $this->pagesOf($page)->find('/about'));
    }

    public function testValuesMissingFromTheFileAndTheSchemeHaveADefaultValue(): void
    {
        $page = $this->fixturePage('/about');

        foreach (['routable', 'listed', 'cacheable'] as $key) {
            $this->assertTrue($page->get($key));
        }

        $this->assertSame([], $page->get('headers'));
        $this->assertSame([], $page->taxonomy());
        $this->assertSame(ResponseStatus::OK, $page->responseStatus());

        // Default values are not part of the data of the page
        $this->assertArrayNotHasKey('routable', $page->data());
        $this->assertArrayNotHasKey('headers', $page->data());
    }

    public function testNewPagesHaveNoPosition(): void
    {
        $page = new Page([], $this->app, $this->pagesFromFixture());
        $page->set('template', 'page');

        // The path is given by `Pages`, when the page is read or saved
        $this->assertInstanceOf(LogicException::class, $this->captureException(LogicException::class, static fn() => $page->set('path', '/about/')));

        $this->assertNull($page->path());
        $this->assertNull($page->route());
        $this->assertFalse($page->isOrderable());
        $this->assertTrue($page->isEmpty());
    }

    public function testPageLoadedEventIsDispatchedWhenAPageIsLoaded(): void
    {
        $loaded = [];
        $this->app->events()->on('pageLoaded', function (PageLoadedEvent $pageLoadedEvent) use (&$loaded): void {
            $loaded[] = $pageLoadedEvent->page();
        });

        $page = $this->temporaryPage('about');

        $this->assertContains($page, $loaded);
    }

    public function testGetHasAndSetWorkForFrontmatterAndRuntimeFields(): void
    {
        $page = $this->fixturePage('/about');

        $this->assertTrue($page->has('title'));
        $this->assertSame($page->title(), $page->get('title'));
        $this->assertSame('fallback', $page->get('missing', 'fallback'));

        $page->set('title', 'Changed title');
        $page->set('customRuntimeValue', 'value');

        $this->assertSame('Changed title', $page->title());
        $this->assertSame('value', $page->get('customRuntimeValue'));
    }

    public function testNumberPrefixAndSlugAreSeparated(): void
    {
        $page = $this->temporaryPage('1-numbered', $this->pagesFromFixture(__DIR__ . '/Fixtures/numbered-site'));

        $this->assertSame(1, $page->num());
        $this->assertSame('numbered', $page->slug());
        $this->assertSame('/numbered/', $page->route());
    }

    public function testTemplateLanguageAndContentFileAreResolvedFromTheFilename(): void
    {
        $page = $this->temporaryPage('about');

        $this->assertSame('page', $page->template()->name());
        $this->assertSame('page.md', basename((string) $page->contentFile()?->path()));
        $this->assertNull($page->language());
        $this->assertSame([], $page->languages()->available()->toArray());
    }

    public function testMultilingualContentSelectsTheRequestedLanguageAndTracksAvailableVersions(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $this->pageAt($pages, '/localized/', 'it');

        $this->assertSame('it', $page->language()?->code());
        $this->assertSame('page.it.md', basename((string) $page->contentFile()?->path()));
        $this->assertSame('Italiano', $page->title());
        $this->assertSame('Questa pagina spiega come è organizzato il sito e dove trovare le sezioni principali.', trim(strip_tags($page->content())));
        $this->assertTrue($page->languages()->available()->has('en'));
        $this->assertTrue($page->languages()->available()->has('it'));
    }

    public function testTemplateNamesWithDashesAreResolvedFromLanguageContentFiles(): void
    {
        $pageTemplate = $this->app->templates()->get('page');
        $this->assertInstanceOf(Template::class, $pageTemplate);
        $template = clone $pageTemplate;
        TestApplication::replaceService(Templates::class, new Templates([...$this->app->templates()->toArray(), 'blog-post' => $template]));

        $pages = $this->pagesFromFixture();
        $path = FileSystem::joinPaths($pages->path(), 'dashed') . '/';
        FileSystem::createDirectory($path);
        FileSystem::write($path . 'blog-post.en.md', "---\ntitle: Dashed\n---\n");

        $page = $this->pageAt($pages, '/dashed/');

        $this->assertSame($template, $page->template());
        $this->assertSame('en', $page->language()?->code());
        $this->assertSame('blog-post.en.md', basename((string) $page->contentFile()?->path()));
    }

    public function testContentFilesWithAMissingTemplateUseTheDefaultTemplate(): void
    {
        $pages = $this->pagesFromFixture();
        $path = FileSystem::joinPaths($pages->path(), 'gallery') . '/';
        FileSystem::createDirectory($path);
        FileSystem::write($path . 'gallery.md', "---\ntitle: Gallery\n---\nContent\n");

        $page = $this->pageAt($pages, '/gallery/');

        $this->assertSame('default', $page->template()->name());
        $this->assertSame('gallery.md', basename((string) $page->contentFile()?->path()));
        $this->assertSame('Gallery', $page->title());
    }

    public function testContentFilesWithAnExistingTemplateArePreferredToTheOnesWithAMissingTemplate(): void
    {
        $pages = $this->pagesFromFixture();
        $path = FileSystem::joinPaths($pages->path(), 'gallery') . '/';
        FileSystem::createDirectory($path);
        FileSystem::write($path . 'gallery.md', "---\ntitle: Gallery\n---\n");
        FileSystem::write($path . 'page.md', "---\ntitle: Page\n---\n");
        FileSystem::write($path . 'zebra.md', "---\ntitle: Zebra\n---\n");

        $page = $this->pageAt($pages, '/gallery/');

        $this->assertSame('page', $page->template()->name());
        $this->assertSame('Page', $page->title());
    }

    public function testRegionalLanguagesAreResolvedFromContentFiles(): void
    {
        $pages = $this->pagesFromFixture();
        $path = FileSystem::joinPaths($pages->path(), 'regional') . '/';
        FileSystem::createDirectory($path);
        FileSystem::write($path . 'page.en-us.md', "---\ntitle: Regional\n---\n");

        $page = $this->pageAt($pages, '/regional/');

        $this->assertSame('page', $page->template()->name());
        $this->assertSame('en-us', $page->language()?->code());
    }

    public function testLanguageCannotBeChangedAfterLoading(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $this->pageAt($pages, '/localized/', 'it');

        $this->captureException(LogicException::class, static fn() => $page->set('language', 'en'));

        $this->assertSame('it', $page->language()?->code());
        $this->assertSame('Italiano', $page->title());
    }

    public function testIconIsReadFromTheSchemeAndCanBeOverridden(): void
    {
        $page = $this->temporaryPage('blog');

        $this->assertSame('page-listing', $page->icon());
        $this->assertSame('page', $this->temporaryPage('about')->icon());

        $pages = $this->pagesFromFixture();
        $path = FileSystem::joinPaths($pages->path(), 'about') . '/';
        FileSystem::write($path . 'page.md', "---\ntitle: About\nicon: custom-icon\n---\n\nContent\n");
        $custom = $this->pageAt($pages, '/about/');

        $this->assertSame('custom-icon', $custom->icon());
    }

    #[DataProvider('statusProvider')]
    public function testPagesArePublishedAccordingToTheirStatus(string $frontmatter, string $status, bool $isPublished): void
    {
        $page = $this->pageAt($this->pagesFromFiles(['about/page.md' => "---\ntitle: About\n{$frontmatter}\n---\n"]), '/about/');

        $this->assertSame($status, $page->status());
        $this->assertSame($status, $page->get('status'));
        $this->assertSame($isPublished, $page->published());
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function statusProvider(): iterable
    {
        yield 'draft' => ['status: draft', 'draft', false];
        yield 'published' => ['status: published', 'published', true];
        yield 'published, whatever the dates are' => ["status: published\npublishDate: '2099-01-01'\nunpublishDate: '2000-01-01'", 'published', true];
        yield 'draft, whatever the dates are' => ["status: draft\npublishDate: '2000-01-01'", 'draft', false];
        yield 'scheduled without dates' => ['status: scheduled', 'scheduled', true];
        yield 'scheduled in the past' => ["status: scheduled\npublishDate: '2000-01-01'", 'scheduled', true];
        yield 'scheduled in the future' => ["status: scheduled\npublishDate: 2099-01-01", 'scheduled', false];
        yield 'scheduled until a date in the past' => ["status: scheduled\nunpublishDate: '2000-01-01'", 'scheduled', false];
        yield 'unknown' => ['status: protected', 'protected', false];
        yield 'capitalized' => ['status: Published', 'published', true];
        yield 'capitalized draft' => ['status: DRAFT', 'draft', false];
        yield 'empty' => ['status:', 'draft', false];
        yield 'empty string' => ["status: ''", 'draft', false];
        yield 'not a string' => ['status: [published]', '', false];
        yield 'status wins over the old key' => ["published: true\nstatus: draft", 'draft', false];

        // Files without a status follow the rules used before Formwork 3.0
        yield 'no status' => ['summary: Text', 'published', true];
        yield 'old key, true' => ['published: true', 'published', true];
        yield 'old key, yes' => ['published: yes', 'published', true];
        yield 'old key, one' => ['published: 1', 'published', true];
        yield 'old key, false' => ['published: false', 'draft', false];
        yield 'old key, quoted false' => ['published: "false"', 'draft', false];
        yield 'old key, off' => ['published: off', 'draft', false];
        yield 'old key, empty' => ['published:', 'draft', false];
        yield 'old key, not a boolean' => ['published: maybe', 'draft', false];
        yield 'old draft with a date' => ["published: false\npublishDate: '2000-01-01'", 'draft', false];
        yield 'old publish date in the past' => ["publishDate: '2000-01-01'", 'published', true];
        yield 'old publish date in the future' => ["publishDate: '2099-01-01'", 'scheduled', false];
        yield 'old unpublish date in the past' => ["unpublishDate: '2000-01-01'", 'scheduled', false];
        yield 'old unpublish date in the future' => ["published: true\nunpublishDate: '2099-01-01'", 'scheduled', true];
        yield 'old date which cannot be read' => ["publishDate: 'next tuesday-ish maybe'", 'scheduled', false];
        yield 'old date which is not a string' => ["publishDate:\n    - '2000-01-01'", 'scheduled', false];
    }

    public function testTheStatusCanBeChanged(): void
    {
        $page = $this->temporaryPage('about');

        $page->set('status', 'draft');
        $this->assertFalse($page->published());

        $page->set('status', 'scheduled');
        $page->set('publishDate', '2099-01-01');
        $this->assertFalse($page->published());

        $page->set('publishDate', '2000-01-01');
        $this->assertTrue($page->published());
    }

    public function testAddedStatusesTellWhetherPagesArePublished(): void
    {
        $pageStatuses = new PageStatuses(App::instance()->config());
        $pageStatuses->add(new PageStatusFixture('protected'));
        $pageStatuses->add(new PageStatusFixture('staged', isPublished: false));
        TestApplication::replaceService(PageStatuses::class, $pageStatuses);

        $pages = $this->pagesFromFiles([
            'a/page.md' => "---\ntitle: A\nstatus: protected\n---\n",
            'b/page.md' => "---\ntitle: B\nstatus: staged\n---\n",
        ]);
        // The options of the field are the statuses of the pages of the application
        TestApplication::replacePages($pages);

        $this->assertSame(['/a/'], $pages->all()->published()->keys());
        $this->assertSame(['/a/'], $pages->where('published', true)->ids()->toArray());
        $this->assertSame(['draft', 'published', 'scheduled', 'protected', 'staged'], array_keys($pages->availableStatuses()));

        // Statuses can be saved only if they are available
        $page = $this->pageAt($pages, '/a/');
        $page->set('status', 'staged');
        $page->save();
        $page->set('status', 'unknown');
        $this->assertInstanceOf(ValidationException::class, $this->captureException(ValidationException::class, static fn() => $page->save()));
    }

    public function testTheOldKeyIsReplacedByTheStatusOnlyWhenThePageChanges(): void
    {
        $pages = $this->pagesFromFiles(['about/page.md' => "---\ntitle: About\npublished: false\nsummary: Text\n---\n"]);
        $page = $this->pageAt($pages, '/about/');

        $page = $page->save();
        $this->assertSame(['title' => 'About', 'published' => false, 'summary' => 'Text'], $page->contentFile()?->frontmatter());

        $page->set('title', 'Changed');
        $page = $page->save();
        $this->assertSame(['title' => 'Changed', 'status' => 'draft', 'summary' => 'Text', 'routable' => true, 'listed' => true, 'cacheable' => true], $page->contentFile()?->frontmatter());
    }

    public function testKeysWithoutAValueInTheFileAreLikeMissingOnes(): void
    {
        $pages = $this->pagesFromFiles(['about/page.md' => "---\ntitle: About\nmetadata:\ntaxonomy:\nresponseStatus:\n---\n"]);
        $page = $this->pageAt($pages, '/about/');

        $this->assertFalse($page->metadata()->has('description'));
        $this->assertSame([], $page->taxonomy());
        $this->assertSame(ResponseStatus::OK, $page->responseStatus());
    }

    public function testMetadataTaxonomyAndResponseStatusAreNormalized(): void
    {
        $page = $this->temporaryPage('about');

        $page->set('metadata', ['description' => 'A description']);
        $page->set('taxonomy', ['tags' => ['php', 'cms']]);
        $page->set('responseStatus', 404);

        $this->assertSame('A description', $page->metadata()->get('description')?->content());
        $this->assertSame(['tags' => ['php', 'cms']], $page->taxonomy());
        $this->assertSame(ResponseStatus::fromCode(404), $page->responseStatus());
    }

    public function testCanonicalRouteIsNormalizedAndNullWhenEmpty(): void
    {
        $page = $this->temporaryPage('about');

        $this->assertNull($page->canonicalRoute());
        $page->set('routes', ['canonical' => 'docs//page']);
        $this->assertSame('/docs/page/', $page->canonicalRoute());
        $page->set('routes.canonical', '/');
        $this->assertSame('/', $page->canonicalRoute());
        $page->set('routes.canonical', '');
        $this->assertNull($page->canonicalRoute());
    }

    #[DataProvider('invalidSlugProvider')]
    public function testInvalidSlugIsRejected(string $slug): void
    {
        $page = $this->temporaryPage('about');

        $this->captureException(InvalidValueException::class, static fn() => $page->set('slug', $slug));
        $this->assertSame('about', $page->slug());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSlugProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['not a valid slug'];
        yield 'underscore' => ['under_score'];
        yield 'leading hyphen' => ['-slug'];
        yield 'trailing hyphen' => ['slug-'];
        yield 'consecutive hyphens' => ['a--b'];
        yield 'slash' => ['a/b'];
        yield 'accented character' => ['perché'];
    }

    public function testInvalidTemplateIsRejected(): void
    {
        $page = $this->temporaryPage('about');

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid page template "does-not-exist"');
        $page->set('template', 'does-not-exist');
    }

    public function testParentCanBeResolvedByRouteAndInvalidParentIsRejected(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $this->temporaryPage('parent', pages: $pages);
        $child = $this->temporaryPage('about', pages: $pages);

        $child->set('parent', $page);
        $this->assertSame($page, $child->parent());

        // Pages with an empty parent belong to the first level
        foreach (['', null] as $parent) {
            $child->set('parent', $page);
            $child->set('parent', $parent);
            $this->assertNull($child->parent());
            $this->assertNull($child->parent());
        }

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid parent');
        $child->set('parent', '/missing-parent');
    }

    #[DataProvider('ownSubtreeParentProvider')]
    public function testPagesCannotBeMovedUnderThemselvesOrTheirDescendants(string $parent): void
    {
        $page = $this->pagesFromFixture()->find('/parent/');
        $this->assertInstanceOf(Page::class, $page);
        $previousParent = $page->parent();

        $invalidValueException = $this->captureException(InvalidValueException::class, fn() => $page->set('parent', $parent));

        $this->assertSame('invalidParent', $invalidValueException->getIdentifier());
        $this->assertSame($previousParent, $page->parent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ownSubtreeParentProvider(): iterable
    {
        yield 'the page itself' => ['/parent/'];
        yield 'a child of the page' => ['/parent/child/'];
    }

    public function testPagesCanBeMovedUnderOtherPages(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $pages->find('/parent/');
        $this->assertInstanceOf(Page::class, $page);

        $page->set('parent', '/about/');

        $this->assertSame($pages->find('/about/'), $page->parent());
    }

    public function testPagesCannotBeSavedWithTheRouteOfAnotherPage(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $pages->find('/original/');
        $this->assertInstanceOf(Page::class, $page);

        $page->set('slug', 'about');

        $invalidValueException = $this->captureException(InvalidValueException::class, fn() => $this->pagesOf($page)->save($page));

        $this->assertSame('alreadyExists', $invalidValueException->getIdentifier());
        $this->assertDirectoryExists($pages->path() . '/original');
    }

    public function testPagesCannotBeMovedWithTheSameRouteOfAnotherPage(): void
    {
        $pages = $this->pagesFromFixture();
        // A numbered copy of the page under the new parent has a different directory name, but the same route
        FileSystem::copyDirectory($pages->path() . '/parent/child', $pages->path() . '/blog/1-child');
        $page = $pages->find('/parent/child/');
        $this->assertInstanceOf(Page::class, $page);

        $page->set('parent', '/blog/');

        $invalidValueException = $this->captureException(InvalidValueException::class, fn() => $this->pagesOf($page)->save($page));

        $this->assertSame('alreadyExists', $invalidValueException->getIdentifier());
        $this->assertDirectoryExists($pages->path() . '/parent/child');
        $this->assertDirectoryDoesNotExist($pages->path() . '/blog/child');
    }

    public function testPagesCannotBeMovedAndRenamedWithTheRouteOfAnotherPage(): void
    {
        $pages = $this->pagesFromFixture();
        FileSystem::moveDirectory($pages->path() . '/blog/hello-world', $pages->path() . '/blog/1-hello-world');
        $page = $pages->find('/parent/child/');
        $this->assertInstanceOf(Page::class, $page);

        // The slug is set first, when it is still unique under the previous parent
        $page->setMultiple(['slug' => 'hello-world', 'parent' => '/blog/']);

        $invalidValueException = $this->captureException(InvalidValueException::class, fn() => $this->pagesOf($page)->save($page));

        $this->assertSame('alreadyExists', $invalidValueException->getIdentifier());
        $this->assertDirectoryExists($pages->path() . '/parent/child');
        $this->assertDirectoryDoesNotExist($pages->path() . '/blog/hello-world');
    }

    public function testPagesCanBeRenamedWithTheSlugOfAPageUnderThePreviousParent(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $pages->find('/original/');
        $this->assertInstanceOf(Page::class, $page);

        $page->setMultiple(['slug' => 'about', 'parent' => '/blog/']);
        $page = $this->pagesOf($page)->save($page);

        $this->assertSame('/blog/about/', $page->route());
        $this->assertDirectoryExists($pages->path() . '/blog/about');
        $this->assertDirectoryExists($pages->path() . '/about');
    }

    /**
     * @param class-string<Throwable> $exception
     */
    #[DataProvider('invalidTaxonomyProvider')]
    public function testRejectsInvalidTaxonomy(mixed $taxonomy, string $exception): void
    {
        $page = $this->temporaryPage('about');

        $this->expectException($exception);

        $page->set('taxonomy', $taxonomy);
    }

    /**
     * @return iterable<string, array{mixed, class-string<Throwable>}>
     */
    public static function invalidTaxonomyProvider(): iterable
    {
        yield 'scalar' => ['not-an-array', TypeError::class];
        yield 'non-string taxonomy name' => [[1 => ['term']], InvalidValueException::class];
        yield 'non-list terms' => [['tags' => 'php'], InvalidValueException::class];
        yield 'non-string term' => [['tags' => [1]], InvalidValueException::class];
    }

    public function testIsEmptyIsTrueOnlyWhenThereIsNoFrontmatter(): void
    {
        $page = $this->temporaryPage('empty');
        $nonEmpty = $this->temporaryPage('about');
        $withoutContentFile = $this->temporaryPage('directory-only');

        $this->assertTrue($page->isEmpty());
        $this->assertFalse($nonEmpty->isEmpty());
        $this->assertTrue($withoutContentFile->isEmpty());
    }

    public function testSaveMovesAndUpdatesThePage(): void
    {
        $page = $this->temporaryPage('about');
        $previousPath = (string) $page->path();

        $page->set('slug', 'renamed');
        $page->set('title', 'After');
        $page->set('content', 'After content');
        $page = $this->pagesOf($page)->save($page);

        // The files of the page are moved with it
        $this->assertDirectoryDoesNotExist($previousPath);
        $this->assertFileExists($page->path() . 'image.svg');

        $this->assertSame('renamed', $page->slug());
        $this->assertSame('After', $page->title());
        $this->assertSame('After content', trim((string) $page->contentFile()?->content()));
        $this->assertDirectoryExists((string) $page->path());
        $this->assertFileExists((string) $page->contentFile()?->path());
    }

    public function testPagesWithUnquotedPublishDatesCanBeSaved(): void
    {
        $pages = $this->pagesFromFiles(['blog/20180615-post/post.md' => "---\ntitle: Post\npublishDate: 2018-06-15\n---\n"]);
        $page = $this->pageAt($pages, '/blog/post/');

        $page->set('title', 'After');
        $this->pagesOf($page)->save($page);

        $this->assertSame(20180615, $page->num());
        $this->assertSame('After', $page->title());
    }

    public function testPagesAreSavedAlsoIfAValueNotModifiedIsNotValid(): void
    {
        $page = $this->pageWithInvalidDate();

        $page->set('num', 3);
        $page = $this->pagesOf($page)->save($page);

        $this->assertStringEndsWith('/3-about/', (string) $page->path());
        $this->assertSame('not a date', $page->contentFile()?->frontmatter()['publishDate']);
    }

    #[DataProvider('fieldsLoadingProvider')]
    public function testPagesAreNotSavedIfAModifiedValueIsNotValid(bool $loadFields): void
    {
        $page = $this->temporaryPage('about');
        $content = FileSystem::read((string) $page->contentFile()?->path());

        if ($loadFields) {
            $page->fields();
        }

        $page->set('slug', 'renamed');
        $page->set('publishDate', 'not a date');

        try {
            $this->pagesOf($page)->save($page);
            $this->fail('A page with a value that is not valid should not be saved');
        } catch (ValidationException) {
            $this->assertSame($content, FileSystem::read((string) $page->contentFile()?->path()));
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function fieldsLoadingProvider(): iterable
    {
        yield 'fields never loaded' => [false];
        yield 'fields already loaded' => [true];
    }

    public function testNewPagesAreSavedOnlyIfAllTheirValuesAreValid(): void
    {
        $pages = $this->pagesFromFixture();
        $page = new Page(['parent' => null, 'slug' => 'new', 'title' => 'New', 'publishDate' => 'not a date'], $this->app, $pages);

        $this->expectException(ValidationException::class);

        $this->pagesOf($page)->save($page);
    }

    public function testNewPagesKeepTheirContent(): void
    {
        $page = new Page(['title' => 'New', 'content' => 'Text'], $this->app, $this->pagesFromFixture());

        $this->assertSame('Text', $page->data()['content']);

        $page = $page->save();

        $this->assertSame('Text', $page->contentFile()?->content());
    }

    public function testValuesOfNewPagesAreConvertedByTheFields(): void
    {
        $page = $this->fixturePage('/about');

        $newPage = new Page(['title' => 'New', 'content' => $page->content()], $this->app, $this->pagesFromFixture());

        $this->assertSame($page->data()['content'], $newPage->data()['content']);
    }

    public function testDefaultsContainStablePageDefaults(): void
    {
        $page = new Page(['parent' => null, 'slug' => 'new'], $this->app, $this->pagesFromFixture());

        $this->assertTrue($page->defaults()['routable']);
        $this->assertSame(200, $page->defaults()['responseStatus']);

        foreach (['routes', 'headers', 'metadata', 'taxonomy'] as $key) {
            $this->assertSame([], $page->defaults()[$key]);
        }
    }

    public function testDefaultValuesAreWrittenAndEmptyOnesAreNot(): void
    {
        $pages = $this->pagesFromFixture();
        $page = new Page(['parent' => null, 'slug' => 'new', 'title' => 'New'], $this->app, $pages);
        $page = $this->pagesOf($page)->save($page);

        $this->assertSame(['title' => 'New', 'status' => 'published', 'routable' => true, 'listed' => true, 'cacheable' => true], $page->contentFile()?->frontmatter());
    }

    public function testInitialValuesAreComputedOnlyWhenThePageIsCreated(): void
    {
        $pages = $this->pagesFromFixture();

        $page = new Page(['parent' => null, 'slug' => 'new', 'title' => 'New'], $this->app, $pages);
        $this->useScheme($page, [], $fields = [
            'title'    => ['type' => 'text'],
            'subtitle' => ['type' => 'text', 'default@' => 'page.title'],
            'note'     => ['type' => 'text', 'default@' => 'page.title'],
        ]);
        $page->set('note', '');

        $this->assertSame('New', $page->get('subtitle'));
        $page = $this->pagesOf($page)->save($page);
        $this->assertSame('New', $page->contentFile()?->frontmatter()['subtitle']);
        $this->assertSame('', $page->contentFile()->frontmatter()['note']);

        // The value does not change with the data it was computed from
        $page = $this->pageAt($pages, '/new/');
        $this->useScheme($page, [], $fields);
        $page->set('title', 'Changed');
        $page = $this->pagesOf($page)->save($page);
        $this->assertSame('New', $page->contentFile()?->frontmatter()['subtitle']);
    }

    public function testDefaultValuesOfTheSchemeAreUsedForMissingValues(): void
    {
        $page = $this->temporaryPage('about');
        $this->useScheme($page, [], [
            'status'               => ['type' => 'text', 'default' => 'draft'],
            'routes.canonical'     => ['type' => 'text', 'default' => '/canonical/'],
            'metadata.description' => ['type' => 'text', 'default' => 'Description'],
        ]);

        $this->assertSame('/canonical/', $page->canonicalRoute());
        $this->assertSame('Description', $page->metadata()->get('description')?->content());

        // The change is written also if it corresponds to the value used when the scheme has no default one
        $page->set('status', 'published');
        $page = $this->pagesOf($page)->save($page);
        $this->assertSame('published', $page->contentFile()?->frontmatter()['status']);
    }

    /**
     * @param array<array-key, mixed> $value
     */
    #[DataProvider('arrayValueProvider')]
    public function testArraysReplaceTheDefaultOnesAsAWhole(string $name, array $value): void
    {
        $fields = [
            'items'       => ['type' => 'array', 'default' => ['a', 'b', 'c']],
            'pairs'       => ['type' => 'array', 'associative' => true, 'default' => ['a' => '1', 'b' => '2']],
            'group.items' => ['type' => 'tags', 'default' => ['a', 'b', 'c']],
            'group.title' => ['type' => 'text', 'default' => 'Title'],
        ];

        $page = $this->temporaryPage('about');
        $this->useScheme($page, [], $fields);
        $page->set($name, $value);
        $page = $this->pagesOf($page)->save($page);

        $frontmatter = $page->contentFile()?->frontmatter() ?? [];
        $this->assertSame($value, Arr::get($frontmatter, $name));
        $this->assertSame('Title', Arr::get($frontmatter, 'group.title'));

        $page = $this->readAgain($page);
        $this->useScheme($page, [], $fields);
        $this->assertSame($value, Arr::from($page->get($name)));
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>}>
     */
    public static function arrayValueProvider(): iterable
    {
        foreach (['items', 'group.items'] as $name) {
            yield "{$name}: the default value" => [$name, ['a', 'b', 'c']];
            yield "{$name}: an item removed" => [$name, ['a', 'c']];
            yield "{$name}: an item added" => [$name, ['a', 'b', 'c', 'd']];
            yield "{$name}: items in another order" => [$name, ['c', 'b', 'a']];
            yield "{$name}: no items" => [$name, []];
        }

        yield 'pairs: the default value' => ['pairs', ['a' => '1', 'b' => '2']];
        yield 'pairs: a pair removed' => ['pairs', ['a' => '1']];
        yield 'pairs: a value changed' => ['pairs', ['a' => '1', 'b' => '3']];
        yield 'pairs: no pairs' => ['pairs', []];
    }

    public function testPagesAndQueriesDoNotMergeTheArraysWithTheDefaultOnes(): void
    {
        $template = $this->app->templates()->get('page');
        $this->assertInstanceOf(Template::class, $template);

        $scheme = $this->app->getService(SchemeFactory::class)->make('pages.custom', ['fields' => [
            'pairs'       => ['type' => 'array', 'associative' => true, 'default' => ['a' => '1', 'b' => '2']],
            'group.pairs' => ['type' => 'array', 'associative' => true, 'default' => ['a' => '1', 'b' => '2']],
            'group.title' => ['type' => 'text', 'default' => 'Title'],
            'metadata'    => ['type' => 'array', 'associative' => true, 'default' => ['author' => 'Me', 'robots' => 'noindex']],
            'taxonomy'    => ['type' => 'array', 'associative' => true, 'default' => ['tag' => ['x'], 'topic' => ['y']]],
        ]]);
        TestApplication::replaceService(Templates::class, new Templates([
            'custom' => new Template('custom', $template->path(), $scheme, $this->app, $this->app->getService(ViewFactory::class)),
        ]));

        $pages = $this->pagesFromFiles([
            'a/custom.md' => "---\ntitle: A\npairs: { a: '1' }\ngroup: { pairs: { a: '1' } }\nmetadata: { author: Me }\ntaxonomy: { tag: [x] }\n---\n",
            'b/custom.md' => "---\ntitle: B\n---\n",
        ]);

        foreach (['pairs', 'group.pairs'] as $name) {
            $this->assertSame(['/a/'], $pages->where("{$name}.a", '1')->ids()->toArray());
            $this->assertSame([], $pages->where("{$name}.b", '2')->ids()->toArray());
            $this->assertSame(['a' => '1'], $this->pageAt($pages, '/a/')->get($name));
            $this->assertSame(['a' => '1', 'b' => '2'], $this->pageAt($pages, '/b/')->get($name));
        }

        // The other fields of the same group still have their default value
        $this->assertSame(['/a/', '/b/'], $pages->where('group.title', 'Title')->ids()->toArray());

        $this->assertTrue($this->pageAt($pages, '/a/')->metadata()->has('author'));
        $this->assertTrue($this->pageAt($pages, '/a/')->metadata()->has('robots'));
        $this->assertTrue($this->pageAt($pages, '/b/')->metadata()->has('robots'));

        $this->assertSame(['tag' => ['x']], $this->pageAt($pages, '/a/')->taxonomy());
        $this->assertSame(['tag' => ['x'], 'topic' => ['y']], $this->pageAt($pages, '/b/')->taxonomy());
    }

    public function testFilesWithoutAStatusHaveTheDefaultOneOfTheScheme(): void
    {
        $template = $this->app->templates()->get('page');
        $this->assertInstanceOf(Template::class, $template);

        $schemeFactory = $this->app->getService(SchemeFactory::class);
        $templates = Arr::map([
            'none'      => [],
            'status'    => ['status' => ['type' => 'text', 'default' => 'draft']],
            'published' => ['published' => ['type' => 'checkbox', 'default' => false]],
        ], fn(array $fields, string $name): Template => new Template($name, $template->path(), $schemeFactory->make("pages.{$name}", ['fields' => $fields]), $this->app, $this->app->getService(ViewFactory::class)));
        TestApplication::replaceService(Templates::class, new Templates($templates));

        $pages = $this->pagesFromFiles([
            'a/none.md'      => "---\ntitle: A\n---\n",
            'b/status.md'    => "---\ntitle: B\n---\n",
            'c/published.md' => "---\ntitle: C\n---\n",
            'd/status.md'    => "---\ntitle: D\npublished: true\n---\n",
        ]);

        // Queries read the files without creating the pages, but the status must be the same
        $this->assertSame(['/a/', '/d/'], $pages->where('status', 'published')->ids()->toArray());
        $this->assertSame(['/b/', '/c/'], $pages->where('status', 'draft')->ids()->toArray());

        foreach (['/a/' => 'published', '/b/' => 'draft', '/c/' => 'draft', '/d/' => 'published'] as $route => $status) {
            $this->assertSame($status, $this->pageAt($pages, $route)->status());
        }

        // The status does not change with the template
        $page = $this->pageAt($pages, '/a/');
        $page->set('template', 'status');
        $page = $page->save();
        $this->assertSame('published', $page->status());
        $this->assertSame('published', $page->contentFile()?->frontmatter()['status']);
    }

    public function testSavedPagesDoNotChangeWithTheDefaultValues(): void
    {
        $page = $this->temporaryPage('about');
        $this->useScheme($page, [], ['posts' => ['type' => 'number', 'default' => 5]]);
        $page->set('title', 'Changed');
        $this->pagesOf($page)->save($page);

        $page = $this->readAgain($page);
        $this->useScheme($page, [], ['posts' => ['type' => 'number', 'default' => 10]]);
        $this->assertSame(5, $page->get('posts'));
    }

    public function testUnchangedPagesAreNotWritten(): void
    {
        $page = $this->temporaryPage('about');
        $contentFile = $page->contentFile();
        $this->pagesOf($page)->save($page);
        $this->assertSame($contentFile, $page->contentFile());

        // The first change adds the default values
        $page->set('title', 'Changed');
        $this->pagesOf($page)->save($page);
        $contentFile = $page->contentFile();

        $page->setMultiple($page->getMultiple(['title', 'content', 'status']));
        $this->pagesOf($page)->save($page);
        $this->assertSame($contentFile, $page->contentFile());
    }

    public function testTheStatusIsAlwaysWritten(): void
    {
        $page = $this->temporaryPage('about');
        $this->assertArrayNotHasKey('status', (array) $page->contentFile()?->frontmatter());

        $page->set('title', 'Changed');
        $page = $this->pagesOf($page)->save($page);
        $this->assertSame('published', $page->contentFile()?->frontmatter()['status']);

        $page->set('status', 'draft');
        $page = $this->pagesOf($page)->save($page);
        $this->assertSame('draft', $page->contentFile()?->frontmatter()['status']);
    }

    public function testPagesWithInvalidValuesCanBeDuplicated(): void
    {
        $page = $this->pageWithInvalidDate();
        $page = $this->pagesOf($page)->duplicate($page, ['title' => 'Copy']);

        $this->assertSame('Copy', $page->title());
        $this->assertSame('not a date', $page->contentFile()?->frontmatter()['publishDate']);
    }

    public function testValuesReadFromFieldsCanBeSetAgain(): void
    {
        $page = $this->temporaryPage('about');
        $page->set('publishDate', '2018-06-15 10:30:00');
        $this->pagesOf($page)->save($page);

        $previousFrontmatter = $page->contentFile()?->frontmatter();
        $previousContent = $page->contentFile()?->content();

        $page->setMultiple($page->getMultiple(['title', 'content', 'publishDate', 'unpublishDate', 'status', 'parent', 'template']));
        $this->pagesOf($page)->save($page);

        $this->assertSame($previousFrontmatter, $page->contentFile()?->frontmatter());
        $this->assertSame($previousContent, $page->contentFile()?->content());
    }

    public function testSaveOmitsRuntimeFieldsFromFrontmatter(): void
    {
        $page = $this->temporaryPage('about');
        $page->set('title', 'After');
        $page->set('slug', 'renamed');
        $page->set('template', 'page');
        $page->set('parent', '');
        $page = $this->pagesOf($page)->save($page);

        $frontmatter = $page->contentFile()?->frontmatter();
        $this->assertIsArray($frontmatter);
        $this->assertSame('After', $frontmatter['title']);
        $this->assertArrayNotHasKey('content', $frontmatter);
        $this->assertArrayNotHasKey('slug', $frontmatter);
        $this->assertArrayNotHasKey('template', $frontmatter);
        $this->assertArrayNotHasKey('parent', $frontmatter);
    }

    public function testNewPagesWithoutAParentBelongToTheFirstLevel(): void
    {
        $pages = $this->pagesFromFixture();
        $page = new Page(['slug' => 'new', 'title' => 'New'], $this->app, $pages);
        $page = $this->pagesOf($page)->save($page);

        $this->assertNull($page->parent());
        $this->assertSame('/new/', $page->route());
        $this->assertSame($page->title(), $this->pageAt($pages, '/new/')->title());
    }

    public function testNestedPagesCanBeMovedToTheFirstLevel(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $this->pageAt($pages, '/parent/child/');
        $page->set('parent', '');
        $page = $this->pagesOf($page)->save($page);

        $this->assertNull($page->parent());
        $this->assertSame('/child/', $page->route());
        $this->assertSame($page->path(), $this->pageAt($pages, '/child/')->path());
        $this->assertNull($pages->find('/parent/child/'));
    }

    public function testSavedPagesCanBeReadAgain(): void
    {
        $page = $this->temporaryPage('about');
        $page->setMultiple([
            'slug'    => 'renamed',
            'title'   => 'Persisted title',
            'content' => 'Persisted content',
        ]);
        $page = $this->pagesOf($page)->save($page);
        $page = $this->readAgain($page);

        $this->assertSame('renamed', $page->slug());
        $this->assertSame('/renamed/', $page->route());
        $this->assertSame('Persisted title', $page->title());
        $this->assertSame('Persisted content', $page->contentFile()?->content());
    }

    public function testPagesAreReadFromTheirCurrentFile(): void
    {
        $page = $this->temporaryPage('about');
        $page->metadata();
        $path = $page->contentFile()?->path();
        $this->assertNotNull($path);

        FileSystem::write($path, "---\ntitle: Reloaded\nmetadata:\n  description: Fresh\n---\nFresh content\n");

        $page = $this->readAgain($page);

        $this->assertSame('Reloaded', $page->title());
        $this->assertSame('Fresh content', $page->contentFile()?->content());
        $this->assertSame('Fresh', $page->metadata()->get('description')?->content());
    }

    public function testStatusAndModificationTimeAreTheOnesOfTheCurrentFile(): void
    {
        $page = $this->temporaryPage('about');
        $file = (string) $page->contentFile()?->path();
        $modifiedBefore = $page->lastModifiedTime();

        $this->assertSame(Page::PAGE_STATUS_PUBLISHED, $page->status());
        $this->assertIsInt($modifiedBefore);

        FileSystem::write($file, "---\ntitle: About\nstatus: draft\n---\nContent\n");
        touch($file, $modifiedBefore + 1000);
        $page = $this->readAgain($page);

        $this->assertSame(Page::PAGE_STATUS_DRAFT, $page->status());
        $this->assertSame($modifiedBefore + 1000, $page->lastModifiedTime());
    }

    public function testDuplicateCreatesAnIndependentCopyAndDeleteRemovesIt(): void
    {
        $page = $this->temporaryPage('original');
        $duplicate = $this->pagesOf($page)->duplicate($page, ['title' => 'Copy']);

        $this->assertNotSame($page, $duplicate);
        $this->assertSame('original-copy', $duplicate->slug());
        $this->assertSame('Copy', $duplicate->title());
        $this->assertDirectoryExists((string) $duplicate->path());
        $this->assertTrue($duplicate->isDeletable());

        $path = $duplicate->path();
        $this->pagesOf($duplicate)->delete($duplicate);
        $this->assertDirectoryDoesNotExist((string) $path);
    }

    public function testSavingChangesTouchesTheSiteContent(): void
    {
        $page = $this->temporaryPage('about');
        $contentPath = $this->pagesOf($page)->path();
        touch($contentPath, time() - 3600);
        clearstatcache();

        $page->set('title', 'Changed');
        $this->pagesOf($page)->save($page);

        clearstatcache();
        $this->assertGreaterThan(time() - 60, filemtime($contentPath));
    }

    public function testSavingAnUnchangedPageWritesNothing(): void
    {
        $page = $this->temporaryPage('about');
        $this->pagesOf($page)->save($page);
        $contentFile = (string) $page->contentFile()?->path();
        $contentPath = $this->pagesOf($page)->path();
        touch($contentFile, $time = time() - 3600);
        touch($contentPath, $time);
        clearstatcache();

        $this->pagesOf($page)->save($page);

        clearstatcache();
        $this->assertSame($time, filemtime($contentFile));
        $this->assertSame($time, filemtime($contentPath));
    }

    public function testNewPagesAreNumberedAfterTheirLastSibling(): void
    {
        $pages = $this->pagesFromFiles([
            'index/page.md'           => "---\ntitle: Home\n---\n",
            'error/page.md'           => "---\ntitle: Not found\n---\n",
            'section/page.md'         => "---\ntitle: Section\n---\n",
            'section/1-first/page.md' => "---\ntitle: First\n---\n",
            'section/3-third/page.md' => "---\ntitle: Third\n---\n",
        ]);
        $page = new Page([], $this->app, $pages);
        $page->setMultiple(['title' => 'New', 'slug' => 'new', 'parent' => '/section/', 'template' => 'page']);

        $page = $this->pagesOf($page)->save($page);

        $this->assertSame(4, $page->num());
        $this->assertDirectoryExists($pages->path() . '/section/4-new');
    }

    public function testDuplicateCopiesTheFilesOfThePageOnlyInItsLanguage(): void
    {
        $page = $this->temporaryPage('about');
        $pages = $this->pagesOf($page);
        FileSystem::write($page->path() . 'image.jpg', 'image');
        FileSystem::write($page->path() . 'image.jpg.meta.yaml', 'alt: Image');
        FileSystem::write($page->path() . 'page.it.md', "---\ntitle: Informazioni\n---\n");
        // The number of the page must not be the one of the copy, even if it has already been read
        $num = $page->num();

        $duplicate = $pages->duplicate($page);
        $files = static fn(Page $page): array => iterator_to_array(FileSystem::listFiles((string) $page->path()), false);

        $this->assertContains('image.jpg.meta.yaml', $files($duplicate));
        $this->assertEqualsCanonicalizing([...$files($duplicate), 'page.it.md'], $files($page));
        $this->assertNotSame($num, $duplicate->num());
        $this->assertSame([], $duplicate->languages()->available()->keys());
        $this->assertFileExists($page->path() . 'page.it.md');
    }

    public function testMovingAPageAndChangingItsTemplateLeavesASingleContentFile(): void
    {
        $page = $this->temporaryPage('about');
        $page->setMultiple(['slug' => 'about-us', 'template' => 'default']);
        $page = $this->pagesOf($page)->save($page);

        $this->assertFileExists($page->path() . 'default.md');
        $this->assertFileDoesNotExist($page->path() . 'page.md');
    }

    public function testSlugsStartingWithANumberAreNotReadAsTheNumberOfThePage(): void
    {
        $pages = $this->pagesFromFiles([
            'index/page.md'      => "---\ntitle: Home\n---\n",
            'error/page.md'      => "---\ntitle: Not found\n---\n",
            'about/page.md'      => "---\ntitle: About\n---\n",
            '2-contacts/page.md' => "---\ntitle: Contacts\n---\n",
        ]);
        $page = $this->pageAt($pages, '/about/');
        $page->set('slug', '10-reasons');

        $page = $pages->save($page);

        $this->assertSame(['/10-reasons/', 3], [$page->route(), $page->num()]);
        $this->assertSame($page->path(), $pages->find('/10-reasons/')?->path());
    }

    public function testPagesCannotBeSavedBeforeTheirParent(): void
    {
        $pages = $this->pagesFromFixture();
        $page = new Page(['title' => 'Child', 'slug' => 'child', 'parent' => new Page(['title' => 'Parent'], $this->app, $pages)], $this->app, $pages);

        $this->expectException(UnexpectedValueException::class);
        $pages->save($page);
    }

    public function testDuplicateDoesNotShareMutableMetadataStateWithTheSource(): void
    {
        $page = $this->temporaryPage('about');
        $page->set('metadata', ['description' => 'Original']);
        $metadataCollection = $page->metadata();

        $duplicate = $this->pagesOf($page)->duplicate($page);
        $duplicate->metadata()->set('description', 'Duplicate');

        $this->assertSame('Original', $metadataCollection->get('description')?->content());
        $this->assertSame('Duplicate', $duplicate->metadata()->get('description')?->content());
    }

    public function testDuplicateGetsAnIndependentDataSet(): void
    {
        $page = $this->temporaryPage('original');
        $originalTitle = $page->title();
        $duplicate = $this->pagesOf($page)->duplicate($page);

        $this->assertSame($originalTitle, $duplicate->title());

        $duplicate->set('title', 'Duplicate');
        $page->set('status', 'draft');

        $this->assertSame($originalTitle, $page->title());
        $this->assertSame('Duplicate', $duplicate->title());
        $this->assertSame('published', $duplicate->status());
    }

    public function testDuplicateFillsTheFirstAvailableCopySlug(): void
    {
        $page = $this->temporaryPage('original');
        $first = $this->pagesOf($page)->duplicate($page);
        $second = $this->pagesOf($page)->duplicate($page);
        $this->pagesOf($first)->delete($first);
        $third = $this->pagesOf($page)->duplicate($page);

        $this->assertSame('original-copy', $third->slug());
        $this->assertSame('original-copy-2', $second->slug());
        // Each copy has its own position, after the pages already existing
        $this->assertSame([1, 2, 3], [$first->num(), $second->num(), $third->num()]);
    }

    public function testDeleteCanRemoveOnlyTheCurrentLanguageOrAllLanguages(): void
    {
        $pages = $this->pagesFromFixture();
        $path = FileSystem::joinPaths($pages->path(), 'localized') . '/';
        $page = $this->pageAt($pages, '/localized/', 'it');

        $this->pagesOf($page)->delete($page);
        $this->assertFileExists($path . 'page.en.md');
        $this->assertFileDoesNotExist($path . 'page.it.md');

        $this->pagesOf($page)->delete($page, allLanguages: true);
        $this->assertDirectoryDoesNotExist($path);
    }

    public function testPagesCanBeSavedDuplicatedAndDeletedFromThemselves(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $this->temporaryPage('original', pages: $pages);

        $page->set('title', 'Changed');
        $page->save('en');
        $duplicate = $page->duplicate(['title' => 'Copy'], 'en');

        $this->assertSame('Changed', $this->pageAt($this->pagesFromPath($pages->path()), '/original/')->title());
        $this->assertSame('Copy', $this->pageAt($this->pagesFromPath($pages->path()), '/original-copy/')->title());

        $duplicate->delete(allLanguages: true);

        $this->assertNull($pages->find('/original-copy/'));
        $this->assertDirectoryDoesNotExist((string) $duplicate->path());
    }

    public function testCollectionsCannotSaveOrDeletePagesByReadingTheirValues(): void
    {
        $pages = $this->pagesFromFixture();
        $count = $pages->query()->count();

        $this->assertCount(0, $pages->all()->filterBy('delete'));
        $this->assertCount(0, $pages->all()->filterBy('duplicate'));
        $this->assertCount($count, $this->pagesFromPath($pages->path())->all());
    }

    public function testPageWithChildrenCannotBeDuplicatedOrDeleted(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $this->temporaryPage('parent', pages: $pages);
        $this->temporaryPage('parent/child', pages: $pages);

        $this->assertFalse($page->isDuplicable());
        $this->assertFalse($page->isDeletable());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Cannot delete a non-deletable page');
        $this->pagesOf($page)->delete($page);
    }

    public function testFilesAndMediaCollectionsAreConsistent(): void
    {
        $page = $this->temporaryPage('about');
        $config = $this->app->config();
        $pagesPath = $config->getString('system.pages.path');
        $config->set('system.pages.path', TESTS_TMP_PATH);
        try {
            $page = $this->readAgain($page);

            $this->assertCount(3, $page->files());
            $this->assertCount(1, $page->images());
            $this->assertCount(1, $page->videos());
            $this->assertCount(1, $page->audios());
            $this->assertCount(3, $page->media());

            // Files of unknown type are not media
            $files = $page->files();
            FileSystem::write(TESTS_TMP_PATH . '/data.json', '{"a": 1}');
            new ReflectionProperty(Page::class, 'files')->setValue($page, new FileCollection([...array_values($files->toArray()), new File(TESTS_TMP_PATH . '/data.json')]));
            $this->assertCount(4, $page->files());
            $this->assertCount(3, $page->media());
        } finally {
            $config->set('system.pages.path', $pagesPath);
        }
    }

    public function testIndexAndErrorPagesAreProtected(): void
    {
        $page = $this->fixturePage('/');
        $error = $this->fixturePage('/error');

        $this->assertTrue($page->isIndexPage());
        $this->assertTrue($error->isErrorPage());
        $this->assertTrue($page->isLocked());
        $this->assertTrue($error->isLocked());
        $this->assertFalse($this->fixturePage('/about')->isLocked());
        $this->assertFalse($page->isDeletable());
        $this->assertFalse($error->isDeletable());
    }

    public function testIndexAndErrorPagesMayBeMissing(): void
    {
        $page = $this->pageAt($this->pagesFromFiles(['about/default.md' => "---\ntitle: About\n---\n"]), '/about/');

        $this->assertFalse($page->isIndexPage());
        $this->assertFalse($page->isErrorPage());
        $this->assertTrue($page->isDeletable());
    }

    public function testContentAndFilePredicatesAreCoherent(): void
    {
        $page = $this->temporaryPage('about');

        $this->assertTrue($page->hasContentFile());
        $this->assertNull($page->parent());
        $this->assertFalse($page->hasChildren());
        $this->assertSame(filemtime((string) $page->contentFile()?->path()), $page->lastModifiedTime());
        $this->assertSame($page->files(), $page->files());
    }

    public function testLifecycleEventsAreDispatchedInOrderWithTheExpectedPages(): void
    {
        $page = $this->temporaryPage('original');

        /** @var list<array{string, Page}> $events */
        $events = [];
        foreach (
            [
                'pageBeforeSave',
                'pageAfterSave',
                'pageBeforeDuplicate',
                'pageAfterDuplicate',
                'pageBeforeDelete',
                'pageAfterDelete',
            ] as $name
        ) {
            $this->app->events()->on($name, function (PageBeforeSaveEvent|PageAfterSaveEvent|PageBeforeDuplicateEvent|PageAfterDuplicateEvent|PageBeforeDeleteEvent|PageAfterDeleteEvent $event) use (&$events): void {
                $events[] = [$event->name(), $event->page()];
            });
        }

        $this->pagesOf($page)->save($page);
        $duplicate = $this->pagesOf($page)->duplicate($page);
        $this->pagesOf($duplicate)->delete($duplicate);

        $this->assertSame(
            ['pageBeforeSave', 'pageAfterSave', 'pageBeforeDuplicate', 'pageAfterDuplicate', 'pageBeforeDelete', 'pageAfterDelete'],
            array_column($events, 0),
        );

        // Save and duplicate events refer to the original page, delete events to the one being deleted
        $this->assertSame(
            [$page, $page, $page, $page, $duplicate, $duplicate],
            array_column($events, 1),
        );
    }

    public function testRenderDispatchesPageRenderEventAndReturnsMarkup(): void
    {
        $page = $this->fixturePage('/about');
        $renderedPage = null;
        $this->app->events()->on('pageRender', function (PageRenderEvent $pageRenderEvent) use (&$renderedPage): void {
            $renderedPage = $pageRenderEvent->page();
        });

        $output = $page->render();

        $this->assertSame($page, $renderedPage);
        $this->assertStringContainsString('<!DOCTYPE html>', $output);
        $this->assertStringContainsString('About', $output);
    }

    public function testPagesChangedByTheControllersAreRenderedOnlyIfTheyReplaceTheCurrentOne(): void
    {
        $page = $this->fixturePage('/about');
        $newPage = $this->fixturePage('/blog');
        $page->set('template', $this->templateWithController(fn(): Page => $this->app->site()->setCurrentPage($newPage)));

        $this->assertSame('rendered', $page->render());

        $this->app->site()->setCurrentPage($page);
        $this->assertSame($newPage->render(), $page->render());
        $this->assertSame($newPage, $this->app->site()->currentPage());
    }

    public function testPagesChangedByTheListenersOfTheRenderEventAreRendered(): void
    {
        $page = $this->fixturePage('/about');
        $newPage = $this->fixturePage('/blog');
        $this->app->events()->on('pageRender', function (PageRenderEvent $pageRenderEvent) use ($page, $newPage): void {
            if ($pageRenderEvent->page() === $page) {
                $this->app->site()->setCurrentPage($newPage);
            }
        });

        $this->app->site()->setCurrentPage($page);

        $this->assertSame($newPage->render(), $page->render());
        $this->assertSame($newPage, $this->app->site()->currentPage());
    }

    public function testTheErrorPageReplacesTheCurrentOneIfItsControllerDoesNotFindAPage(): void
    {
        $page = $this->fixturePage('/about');
        $page->set('template', $this->templateWithController(static fn() => throw new PageNotFoundException()));

        $this->captureException(PageNotFoundException::class, $page->render(...));

        $this->app->site()->setCurrentPage($page);
        $output = $page->render();

        $this->assertTrue($this->app->site()->currentPage()?->isErrorPage());
        $this->assertSame($this->app->site()->currentPage()->render(), $output);
    }

    public function testPagesReplacingEachOtherAreReported(): void
    {
        $page = $this->fixturePage('/about');
        $otherPage = $this->fixturePage('/blog');
        $page->set('template', $this->templateWithController(fn(): Page => $this->app->site()->setCurrentPage($otherPage)));
        $otherPage->set('template', $this->templateWithController(fn(): Page => $this->app->site()->setCurrentPage($page)));
        $this->app->site()->setCurrentPage($page);

        $this->expectException(RenderingException::class);
        $this->expectExceptionMessageIsOrContains('Recursion in the rendering of the page "/about/"');

        $page->render();
    }

    public function testPagesRenderingEachOtherAreReportedAndCanBeRenderedAgain(): void
    {
        $page = $this->fixturePage('/about');
        $otherPage = $this->fixturePage('/blog');
        $page->set('template', $this->templateWithController(static fn(): string => $otherPage->render()));
        $otherPage->set('template', $this->templateWithController(static fn(): string => $page->render()));

        $this->assertStringContainsString('"/about/"', $this->captureException(RenderingException::class, $page->render(...))->getMessage());

        $otherPage->set('template', $this->templateWithController(static fn(): null => null));

        $this->assertSame('rendered', $page->render());
        $this->assertSame('rendered', $page->render());
    }

    public function testPagesWithoutANumberAreListedButNotOrderable(): void
    {
        $page = $this->fixturePage('/about');

        $this->assertNull($page->num());
        $this->assertTrue($page->get('listed'));
        $this->assertFalse($page->isOrderable());
    }

    public function testNumberedPagesAreListedAndOrderable(): void
    {
        $page = $this->temporaryPage('1-numbered', $this->pagesFromFixture(__DIR__ . '/Fixtures/numbered-site'));

        $this->assertSame(1, $page->num());
        $this->assertTrue($page->get('listed'));
        $this->assertTrue($page->isOrderable());
    }

    #[DataProvider('validSlugProvider')]
    public function testValidSlugIsAccepted(string $slug): void
    {
        $page = $this->temporaryPage('about');

        $page->set('slug', $slug);

        $this->assertSame($slug, $page->slug());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validSlugProvider(): iterable
    {
        yield 'lowercase' => ['renamed'];
        yield 'mixed case' => ['Mixed-Case'];
        yield 'digits only' => ['2024'];
        yield 'hyphenated' => ['my-new-page-2'];
    }

    public function testChangingSlugPreservesPathIdentityUntilSave(): void
    {
        $page = $this->temporaryPage('about');
        $path = $page->path();

        $page->set('slug', 'renamed');

        $this->assertSame($path, $page->path());
        $this->assertSame('renamed', $page->slug());
    }

    public function testPagesCanBeRetrievedInAnotherLanguage(): void
    {
        $pages = $this->pagesFromFixture();
        $path = '/localized/';

        $page = $this->pageAt($pages, $path, 'it');
        $this->assertSame('it', $page->language()?->code());
        $this->assertSame($page, $this->pageAt($pages, $path));
        $this->assertSame($page, $this->pageAt($pages, $path, 'it'));

        $englishPage = $this->pageAt($pages, $path, 'en');
        $this->assertSame('en', $englishPage->language()?->code());
        $this->assertSame('English', $englishPage->title());

        // The page is the one found from now on, so that it is the same also among its siblings
        $this->assertSame($englishPage, $this->pageAt($pages, $path));
        $this->assertTrue($englishPage->inclusiveSiblings()->contains($englishPage));
    }

    public function testMovedPagesUpdateTheirFilesAndChildren(): void
    {
        $page = $this->temporaryPage('about');
        FileSystem::createDirectory($page->path() . 'child');
        FileSystem::write($page->path() . 'child/page.md', "---\ntitle: Child\n---\n");

        $this->assertCount(1, $page->children());
        $this->assertNotEmpty($page->files()->toArray());

        $page->set('slug', 'moved');
        $page = $this->pagesOf($page)->save($page);

        $this->assertSame('/moved/', $page->route());
        $this->assertSame(['/moved/child/'], $page->children()->everyItem()->route()->values());

        foreach ($page->files() as $file) {
            $this->assertStringContainsString('/moved/', $file->path());
            $this->assertFileExists($file->path());
        }
    }

    public function testProtectedSettersCannotBeCalledDirectly(): void
    {
        $page = $this->temporaryPage('about');

        $this->expectException(BadMethodCallException::class);

        // @phpstan-ignore method.protected
        $page->setLanguage(null);
    }

    public function testRemovedResponseStatusIsTheDefaultOne(): void
    {
        $page = $this->temporaryPage('about');
        $page->set('responseStatus', 503);

        $page->set('responseStatus', null);

        $this->assertSame(ResponseStatus::OK, $page->responseStatus());
    }

    public function testPagesWithChildrenAreNotDuplicated(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $this->temporaryPage('parent', pages: $pages);
        $this->temporaryPage('parent/child', pages: $pages);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Cannot duplicate a non-duplicable page');
        $this->pagesOf($page)->duplicate($page);
    }

    public function testModificationTimeComesFromTheContentFileOrTheDirectory(): void
    {
        $page = $this->temporaryPage('directory-only');

        $this->assertNull(new Page([], $this->app, $this->pages)->lastModifiedTime());
        $this->assertSame(FileSystem::lastModifiedTime((string) $page->path()), $page->lastModifiedTime());
    }

    public function testResponseStatusIsReadFromItsCode(): void
    {
        $page = $this->pageAt($this->pagesFromFiles([
            'index/page.md' => "---\ntitle: Home\n---\n",
            'error/page.md' => "---\ntitle: Error\n---\n",
            'about/page.md' => "---\ntitle: About\nresponseStatus: 503\n---\n",
        ]), '/about/');

        $this->assertSame(ResponseStatus::ServiceUnavailable, $page->responseStatus());
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProvider('errorPagesProvider')]
    public function testErrorPagesAreNotFoundUnlessTheyHaveAnotherStatus(array $files, ResponseStatus $responseStatus): void
    {
        $page = $this->pageAt($this->pagesFromFiles(['index/page.md' => "---\ntitle: Home\n---\n", ...$files]), '/error/');

        $this->assertSame($responseStatus, $page->responseStatus());
    }

    /**
     * @return iterable<string, array{array<string, string>, ResponseStatus}>
     */
    public static function errorPagesProvider(): iterable
    {
        yield 'without content' => [['error/.keep' => ''], ResponseStatus::NotFound];
        yield 'without a status' => [['error/page.md' => "---\ntitle: Error\n---\n"], ResponseStatus::NotFound];
        yield 'with another status' => [['error/page.md' => "---\ntitle: Error\nresponseStatus: 410\n---\n"], ResponseStatus::Gone];
    }

    public function testFilesWithoutAFrontmatterArePagesWithOnlyTheContent(): void
    {
        $page = $this->pageAt($this->pagesFromFiles(['about/page.md' => "# About\n"]), '/about/');

        $this->assertTrue($page->hasContentFile());
        $this->assertTrue($page->published());
        $this->assertSame('# About', $page->data()['content']);
    }

    public function testMetadataFilesAreNotFilesOfThePage(): void
    {
        $page = $this->temporaryPage('about');
        FileSystem::write($page->path() . 'image.svg.meta.yaml', "alt: Image\n");
        $config = $this->app->config();
        $pagesPath = $config->getString('system.pages.path');
        $config->set('system.pages.path', TESTS_TMP_PATH);

        try {
            $page = $this->readAgain($page);

            $this->assertCount(3, $page->files());
            $this->assertSame('Image', $page->files()->get('image.svg')?->get('alt'));
        } finally {
            $config->set('system.pages.path', $pagesPath);
        }
    }

    public function testPagesCannotBeSavedInAnUnavailableLanguage(): void
    {
        $page = $this->temporaryPage('about');

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid page language');
        $this->pagesOf($page)->save($page, 'xx');
    }

    public function testPagesAreSavedInTheGivenLanguage(): void
    {
        $page = $this->temporaryPage('about');

        $page->set('title', 'About us');
        $this->pagesOf($page)->save($page, 'en');

        $this->assertFileExists($page->path() . 'page.en.md');
    }

    public function testUnchangedPagesAreSavedInAnotherLanguage(): void
    {
        TestApplication::replaceService(Languages::class, new Languages(['available' => ['en', 'it'], 'default' => 'en']));
        $pages = $this->pagesFromFixture();
        $path = FileSystem::joinPaths($pages->path(), 'localized') . '/';
        FileSystem::delete($path . 'page.it.md');

        $page = $this->pageAt($pages, '/localized/', 'en');
        $this->pagesOf($page)->save($page, 'it');

        $this->assertFileExists($path . 'page.it.md');
    }

    public function testMissingTranslationsStartFromTheAvailableLanguage(): void
    {
        TestApplication::replaceService(Languages::class, new Languages(['available' => ['en', 'it'], 'default' => 'en']));
        $pages = $this->pagesFromFiles(['about/page.en.md' => "---\ntitle: About\n---\nText\n"]);

        $page = $this->pageAt($pages, '/about/', 'it');
        $this->assertSame('it', $page->language()?->code());
        $this->assertSame('About', $page->title());

        $page->set('title', 'Chi siamo');
        $page->save();

        $this->assertSame('Chi siamo', new ContentFile($page->path() . 'page.it.md')->frontmatter()['title']);
        $this->assertSame('About', new ContentFile($page->path() . 'page.en.md')->frontmatter()['title']);
    }

    public function testChangingTheTemplateReplacesTheContentFile(): void
    {
        $page = $this->temporaryPage('about');
        $path = (string) $page->path();

        $page->set('template', 'default');
        $this->pagesOf($page)->save($page);

        $this->assertFileExists($path . 'default.md');
        $this->assertFileDoesNotExist($path . 'page.md');
    }

    public function testSettingTheSameSlugDoesNotChangeThePage(): void
    {
        $page = $this->fixturePage('/about');

        $page->set('slug', 'about');

        $this->assertSame('/about/', $page->route());
    }

    #[DataProvider('protectedPageChangeProvider')]
    public function testIndexAndErrorPagesCannotBeRenamedOrMoved(string $route, string $key, string $value, string $message): void
    {
        $page = $this->fixturePage($route);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains($message);
        $page->set($key, $value);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function protectedPageChangeProvider(): iterable
    {
        yield 'renamed index page' => ['/', 'slug', 'home', 'Cannot change slug of index or error pages'];
        yield 'renamed error page' => ['/error', 'slug', 'missing', 'Cannot change slug of index or error pages'];
        yield 'moved index page' => ['/', 'parent', '/about/', 'Cannot change parent of index or error pages'];
    }

    public function testDescendantsAreSortedAsTheChildren(): void
    {
        $page = $this->sectionWithScheme(['children' => ['sort' => ['title' => 'asc']]]);

        $this->assertSame(['/section/second/', '/section/third/', '/section/first/'], $page->descendants()->keys());
    }

    public function testChildrenAreSortedAsDefinedByTheScheme(): void
    {
        $pages = $this->pagesFromFiles([
            'index/page.md'             => "---\ntitle: Home\n---\n",
            'error/page.md'             => "---\ntitle: Not found\n---\n",
            'blog/blog.md'              => "---\ntitle: Blog\n---\n",
            'blog/20240506-old/post.md' => "---\ntitle: Old\npublishDate: '2024-05-06 10:00:00'\n---\n",
            'blog/ancient/post.md'      => "---\ntitle: Ancient\npublishDate: 1960-01-01\n---\n",
            'blog/first/post.md'        => "---\ntitle: First\npublishDate: '2024-05-06 09:00:00'\n---\n",
            'blog/new/post.md'          => "---\ntitle: New\npublishDate: 2025-01-01\n---\n",
            'blog/undated/post.md'      => "---\ntitle: Undated\n---\n",
            'blog/unparsable/post.md'   => "---\ntitle: Unparsable\npublishDate: someday\n---\n",
        ]);
        // Pages without a valid publish date are sorted by the modification time of their content file
        touch($pages->path() . '/blog/undated/post.md', (int) mktime(12, 0, 0, 3, 4, 2024));
        touch($pages->path() . '/blog/unparsable/post.md', (int) mktime(12, 0, 0, 3, 4, 2023));

        $blog = $this->pageAt($pages, '/blog/');

        $this->assertFalse($this->pageAt($pages, '/blog/new/')->isOrderable());
        $this->assertSame(['new', 'old', 'first', 'undated', 'unparsable', 'ancient'], $this->childrenSlugs($blog));
        $this->assertSame('new', $this->pageAt($pages, '/blog/old/')->previousSibling()?->slug());
        $this->assertSame('first', $this->pageAt($pages, '/blog/old/')->nextSibling()?->slug());
    }

    public function testSortedPagesAreNotNumberedAndKeepTheirDirectoryIfThePublishDateChanges(): void
    {
        $pages = $this->pagesFromFiles([
            'index/page.md'             => "---\ntitle: Home\n---\n",
            'error/page.md'             => "---\ntitle: Not found\n---\n",
            'blog/blog.md'              => "---\ntitle: Blog\n---\n",
            'blog/20240506-old/post.md' => "---\ntitle: Old\npublishDate: '2024-05-06'\n---\n",
        ]);

        $old = $this->pageAt($pages, '/blog/old/');
        $old->set('publishDate', '2025-01-01');
        $old = $this->pagesOf($old)->save($old);
        $this->assertDirectoryExists($pages->path() . '/blog/20240506-old');
        $this->assertFalse($old->isOrderable());

        $page = new Page([], $this->app, $pages);
        $page->setMultiple(['title' => 'New', 'slug' => 'new', 'parent' => '/blog/', 'template' => 'post']);
        $page = $this->pagesOf($page)->save($page);
        $this->assertNull($page->num());
        $this->assertDirectoryExists($pages->path() . '/blog/new');
        $this->assertTrue($page->get('listed'));
        $this->assertSame(['title' => 'New', 'status' => 'published', 'routable' => true, 'listed' => true, 'cacheable' => true], $page->contentFile()?->frontmatter());

        // A number given to a new page is kept
        $numbered = $pages->create(['title' => 'Numbered', 'slug' => 'numbered', 'parent' => '/blog/', 'template' => 'post', 'num' => 5]);
        $pages->save($numbered);
        $this->assertDirectoryExists($pages->path() . '/blog/5-numbered');

        $duplicate = $this->pagesOf($old)->duplicate($old);
        $this->assertDirectoryExists($pages->path() . '/blog/old-copy');
        $this->assertTrue($duplicate->get('listed'));
    }

    /**
     * @param array<string, string> $sort
     * @param list<string>          $expected
     */
    #[DataProvider('childrenSortProvider')]
    public function testChildrenCanBeSortedByAnyField(array $sort, array $expected): void
    {
        $page = $this->sectionWithScheme(['children' => ['sort' => $sort]]);

        $this->assertSame($expected, $this->childrenSlugs($page));
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function childrenSortProvider(): iterable
    {
        yield 'no option' => [[], ['first', 'second', 'third']];
        yield 'ascending' => [['title' => 'asc'], ['second', 'third', 'first']];
        yield 'descending' => [['title' => 'desc'], ['first', 'third', 'second']];
        yield 'more fields' => [['group' => 'asc', 'title' => 'desc'], ['third', 'first', 'second']];
    }

    public function testInvalidSortDirectionsAreRejected(): void
    {
        $page = $this->sectionWithScheme(['children' => ['sort' => ['title' => 'down']]]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid direction "down" to sort by "title"');
        $page->children();
    }

    public function testTheSchemeDefinesWhetherPagesAllowChildrenAndCanBeReordered(): void
    {
        $child = $this->sectionWithScheme([])->children()->first();
        $this->assertInstanceOf(Page::class, $child);
        $this->assertTrue($child->isOrderable());
        $this->assertTrue($child->allowsChildren());

        $child = $this->sectionWithScheme(['children' => ['orderable' => false]])->children()->first();
        $this->assertInstanceOf(Page::class, $child);
        $this->assertFalse($child->isOrderable());

        $child = $this->sectionWithScheme([])->children()->first();
        $this->assertInstanceOf(Page::class, $child);
        $this->useScheme($child, ['orderable' => false, 'children' => false]);
        $this->assertFalse($child->isOrderable());
        $this->assertFalse($child->allowsChildren());
        // Values in the page are ignored
        $child->setMultiple(['orderable' => true, 'allowChildren' => true]);
        $this->assertFalse($child->isOrderable());
        $this->assertFalse($child->allowsChildren());
    }

    public function testMetadataCanBeSetAsACollection(): void
    {
        $page = $this->temporaryPage('about');
        $metadataCollection = new MetadataCollection(['description' => new Metadata('description', 'About us')]);

        $page->set('metadata', $metadataCollection);

        $this->assertSame('About us', $page->metadata()->get('description')?->content());
        // The metadata of the site are kept, like when an array is set
        $this->assertTrue($page->metadata()->has('charset'));

        $page = $page->save();

        $this->assertSame(['description' => 'About us'], $page->contentFile()?->frontmatter()['metadata'] ?? null);
    }

    public function testTheSlugOfNewPagesIsObtainedFromTheTitle(): void
    {
        $pages = $this->pagesFromFiles(['about/page.md' => "---\ntitle: About\n---\n"]);

        $page = new Page(['title' => 'A new page!'], $this->app, $pages);
        $page = $page->save();

        $this->assertSame('a-new-page', $page->slug());
        $this->assertSame('/a-new-page/', $page->route());
        $this->assertDirectoryExists((string) $page->path());

        $this->assertSame('page', new Page(['title' => '???'], $this->app, $pages)->slug());
        $this->assertSame('page', new Page([], $this->app, $pages)->slug());
        $this->assertSame('given', new Page(['title' => 'Title', 'slug' => 'given'], $this->app, $pages)->slug());
    }

    public function testPagesWithoutAPathHaveNoRelatives(): void
    {
        $page = new Page([], $this->app, $this->pages);

        $this->assertCount(0, $page->children());
        $this->assertCount(0, $page->descendants());
        $this->assertSame([$page], $page->inclusiveSiblings()->values());
    }

    public function testUrisCanIncludeALanguage(): void
    {
        $page = $this->fixturePage('/about');

        $this->assertStringEndsWith('/it/about/', $page->uri(includeLanguage: 'it'));
    }

    public function testAbsoluteUrisAreTheOnesOfTheSite(): void
    {
        TestApplication::replaceRequest(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'example.test', 'SERVER_PORT' => '443', 'HTTPS' => 'on']));

        $this->assertSame('https://example.test/about/', $this->fixturePage('/about')->absoluteUri());
    }

    private function fixturePage(string $route): Page
    {
        $page = $this->pages->find($route);

        return $page ?? $this->fail(sprintf('Fixture page %s was not found', $route));
    }

    private function pageWithInvalidDate(): Page
    {
        return $this->pageAt($this->pagesFromFiles([
            'index/page.md' => "---\ntitle: Home\n---\n",
            'error/page.md' => "---\ntitle: Error\n---\n",
            'about/page.md' => "---\ntitle: About\npublishDate: not a date\n---\n",
        ]), '/about/');
    }

    private function temporaryPage(string $relativePath, ?Pages $pages = null): Page
    {
        $pages ??= $this->pagesFromFixture();
        $path = FileSystem::joinPaths($pages->path(), trim($relativePath, '/')) . '/';
        FileSystem::assertExists($path);

        // The number of the folder is not part of the route
        return $this->pageAt($pages, '/' . preg_replace('~(^|/)\d+-~', '$1', trim($relativePath, '/')) . '/');
    }

    /**
     * Get a page having three children and a scheme with the given options
     *
     * @param array<string, mixed> $options
     */
    private function sectionWithScheme(array $options): Page
    {
        $page = $this->pageAt($this->pagesFromFiles([
            'section/page.md'          => "---\ntitle: Section\n---\n",
            'section/1-first/page.md'  => "---\ntitle: C\ngroup: 2\n---\n",
            'section/2-second/page.md' => "---\ntitle: A\ngroup: 2\n---\n",
            'section/3-third/page.md'  => "---\ntitle: B\ngroup: 1\n---\n",
        ]), '/section/');

        $this->useScheme($page, $options);

        return $page;
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $fields
     */
    private function useScheme(Page $page, array $options, array $fields = []): void
    {
        $scheme = $this->app->getService(SchemeFactory::class)->make('pages.custom', ['title' => 'Custom', 'options' => $options, 'fields' => $fields]);

        new ReflectionProperty(Page::class, 'scheme')->setValue($page, $scheme);
    }

    /**
     * @return list<string>
     */
    private function childrenSlugs(Page $page): array
    {
        return array_values($page->children()->everyItem()->slug()->toArray());
    }

    /**
     * Get a template whose controller executes the given function
     */
    private function templateWithController(Closure $controller): Template
    {
        $template = $this->createStub(Template::class);
        $template->method('scheme')->willReturn($this->app->schemes()->get('pages.page'));
        $template->method('render')->willReturn('rendered');
        $template->method('loadController')->willReturnCallback(static function () use ($controller): array {
            $controller();
            return [];
        });

        return $template;
    }
}
