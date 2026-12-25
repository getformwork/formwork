<?php

namespace Formwork\Tests\Unit\Pages;

use BadMethodCallException;
use Formwork\App;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Http\ResponseStatus;
use Formwork\Languages\Languages;
use Formwork\Pages\Events\PageAfterDeleteEvent;
use Formwork\Pages\Events\PageAfterDuplicateEvent;
use Formwork\Pages\Events\PageAfterSaveEvent;
use Formwork\Pages\Events\PageBeforeDeleteEvent;
use Formwork\Pages\Events\PageBeforeDuplicateEvent;
use Formwork\Pages\Events\PageBeforeSaveEvent;
use Formwork\Pages\Events\PageLoadedEvent;
use Formwork\Pages\Events\PageRenderEvent;
use Formwork\Pages\Metadata;
use Formwork\Pages\MetadataCollection;
use Formwork\Pages\Page;
use Formwork\Schemes\SchemeFactory;
use Formwork\Site;
use Formwork\Templates\Template;
use Formwork\Templates\Templates;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use RuntimeException;
use Throwable;
use TypeError;
use UnexpectedValueException;

#[CoversClass(Page::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageTest extends TestCase
{
    use BuildsPageSites;

    private App $app;

    private Site $fixtureSite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = App::instance();
        $this->fixtureSite = $this->siteFromFixture();
    }

    public function testLoadsFixturePageAndExposesCoreProperties(): void
    {
        $page = $this->fixturePage('/about');

        $this->assertTrue($page->hasLoaded());
        $this->assertSame('page', $page->getModelIdentifier());
        $this->assertSame('about', $page->slug());
        $this->assertSame('/about/', $page->route());
        $this->assertStringEndsWith('/about/', $page->uri('', false));
        $this->assertStringEndsWith('/about/', (string) $page->path());
        $this->assertSame('/about/', $page->relativePath());
        $this->assertSame($page->path(), $page->contentPath());
        $this->assertSame('page.md', basename((string) $page->contentFile()?->path()));
        $this->assertNull($page->num());
        $this->assertSame(1, $page->level());
        $this->assertSame($page->title(), (string) $page);
        $this->assertSame($page, $page->site()->findPage('/about'));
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
        $page = new Page(['site' => $this->siteFromFixture()], $this->app);
        $page->set('template', 'page');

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
        $page = $this->temporaryPage('1-numbered', $this->siteFromFixture(__DIR__ . '/Fixtures/numbered-site'));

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
        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'localized') . '/';

        $page = new Page(['site' => $site, 'path' => $path, 'language' => 'it'], $this->app);

        $this->assertSame('it', $page->language()?->code());
        $this->assertSame('page.it.md', basename((string) $page->contentFile()?->path()));
        $this->assertSame('Italiano', $page->title());
        $this->assertSame('Questa pagina spiega come è organizzato il sito e dove trovare le sezioni principali.', trim(strip_tags($page->content())));
        $this->assertTrue($page->languages()->available()->has('en'));
        $this->assertTrue($page->languages()->available()->has('it'));
    }

    public function testTemplateNamesWithDashesAreResolvedFromLanguageContentFiles(): void
    {
        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'dashed') . '/';
        FileSystem::createDirectory($path);
        FileSystem::write($path . 'blog-post.en.md', "---\ntitle: Dashed\n---\n");

        $pageTemplate = $site->templates()->get('page');
        $this->assertInstanceOf(Template::class, $pageTemplate);
        $template = clone $pageTemplate;
        $templates = new Templates([...$site->templates()->toArray(), 'blog-post' => $template]);
        new ReflectionProperty(Site::class, 'templates')->setValue($site, $templates);

        $page = new Page(['site' => $site, 'path' => $path], $this->app);

        $this->assertSame($template, $page->template());
        $this->assertSame('en', $page->language()?->code());
        $this->assertSame('blog-post.en.md', basename((string) $page->contentFile()?->path()));
    }

    public function testContentFilesWithAMissingTemplateUseTheDefaultTemplate(): void
    {
        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'gallery') . '/';
        FileSystem::createDirectory($path);
        FileSystem::write($path . 'gallery.md', "---\ntitle: Gallery\n---\nContent\n");

        $page = new Page(['site' => $site, 'path' => $path], $this->app);

        $this->assertSame('default', $page->template()->name());
        $this->assertSame('gallery.md', basename((string) $page->contentFile()?->path()));
        $this->assertSame('Gallery', $page->title());
    }

    public function testContentFilesWithAnExistingTemplateArePreferredToTheOnesWithAMissingTemplate(): void
    {
        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'gallery') . '/';
        FileSystem::createDirectory($path);
        FileSystem::write($path . 'gallery.md', "---\ntitle: Gallery\n---\n");
        FileSystem::write($path . 'page.md', "---\ntitle: Page\n---\n");
        FileSystem::write($path . 'zebra.md', "---\ntitle: Zebra\n---\n");

        $page = new Page(['site' => $site, 'path' => $path], $this->app);

        $this->assertSame('page', $page->template()->name());
        $this->assertSame('Page', $page->title());
    }

    public function testRegionalLanguagesAreResolvedFromContentFiles(): void
    {
        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'regional') . '/';
        FileSystem::createDirectory($path);
        FileSystem::write($path . 'page.en-us.md', "---\ntitle: Regional\n---\n");

        $page = new Page(['site' => $site, 'path' => $path], $this->app);

        $this->assertSame('page', $page->template()->name());
        $this->assertSame('en-us', $page->language()?->code());
    }

    public function testLanguageCannotBeChangedAfterLoading(): void
    {
        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'localized') . '/';
        $page = new Page(['site' => $site, 'path' => $path, 'language' => 'it'], $this->app);

        $this->captureException(LogicException::class, static fn() => $page->set('language', 'en'));

        $this->assertSame('it', $page->language()?->code());
        $this->assertSame('Italiano', $page->title());
    }

    public function testIconIsReadFromTheSchemeAndCanBeOverridden(): void
    {
        $page = $this->temporaryPage('blog');

        $this->assertSame('page-listing', $page->icon());
        $this->assertSame('page', $this->temporaryPage('about')->icon());

        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'about') . '/';
        FileSystem::write($path . 'page.md', "---\ntitle: About\nicon: custom-icon\n---\n\nContent\n");
        $custom = new Page(['site' => $site, 'path' => $path], $this->app);

        $this->assertSame('custom-icon', $custom->icon());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('statusProvider')]
    public function testStatusHonoursPublishedAndDateWindows(array $data, string $expectedStatus): void
    {
        $page = $this->temporaryPage('about');

        foreach ($data as $key => $value) {
            $page->set($key, $value);
        }

        $this->assertSame($expectedStatus, $page->status());
        $this->assertSame($expectedStatus === Page::PAGE_STATUS_PUBLISHED, $page->isPublished());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function statusProvider(): iterable
    {
        yield 'published by default' => [[], Page::PAGE_STATUS_PUBLISHED];
        yield 'explicitly published' => [['published' => true], Page::PAGE_STATUS_PUBLISHED];
        yield 'explicitly not published' => [['published' => false], Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'publish date in the past' => [['publishDate' => '2000-01-01'], Page::PAGE_STATUS_PUBLISHED];
        yield 'publish date in the future' => [['publishDate' => '2099-01-01'], Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'unpublish date in the future' => [['unpublishDate' => '2099-01-01'], Page::PAGE_STATUS_PUBLISHED];
        yield 'unpublish date in the past' => [['unpublishDate' => '2000-01-01'], Page::PAGE_STATUS_NOT_PUBLISHED];
        yield 'inside the publication window' => [
            ['publishDate' => '2000-01-01', 'unpublishDate' => '2099-01-01'],
            Page::PAGE_STATUS_PUBLISHED,
        ];
        yield 'window already closed' => [
            ['publishDate' => '2000-01-01', 'unpublishDate' => '2001-01-01'],
            Page::PAGE_STATUS_NOT_PUBLISHED,
        ];
        yield 'window not opened yet' => [
            ['publishDate' => '2098-01-01', 'unpublishDate' => '2099-01-01'],
            Page::PAGE_STATUS_NOT_PUBLISHED,
        ];
        yield 'not published overrides a valid window' => [
            ['published' => false, 'publishDate' => '2000-01-01', 'unpublishDate' => '2099-01-01'],
            Page::PAGE_STATUS_NOT_PUBLISHED,
        ];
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
        $page->set('canonicalRoute', 'docs//page/');
        $this->assertSame('docs/page/', $page->canonicalRoute());
        $page->set('canonicalRoute', null);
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
        $this->expectExceptionMessageIsOrContains('Invalid page template');
        $page->set('template', 'does-not-exist');
    }

    public function testParentCanBeResolvedByRouteAndInvalidParentIsRejected(): void
    {
        $site = $this->siteFromFixture();
        $page = $this->temporaryPage('parent', site: $site);
        $child = $this->temporaryPage('about', site: $site);

        $child->set('parent', $page);
        $this->assertSame($page, $child->parent());

        // Pages with an empty parent belong to the first level
        foreach (['', null, $site] as $parent) {
            $child->set('parent', $page);
            $child->set('parent', $parent);
            $this->assertSame($site, $child->parent());
        }

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid parent');
        $child->set('parent', '/missing-parent');
    }

    #[DataProvider('ownSubtreeParentProvider')]
    public function testPagesCannotBeMovedUnderThemselvesOrTheirDescendants(string $parent): void
    {
        $page = $this->siteFromFixture()->findPage('/parent/');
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
        $site = $this->siteFromFixture();
        $page = $site->findPage('/parent/');
        $this->assertInstanceOf(Page::class, $page);

        $page->set('parent', '/about/');

        $this->assertSame($site->findPage('/about/'), $page->parent());
    }

    public function testPagesCannotBeSavedWithTheRouteOfAnotherPage(): void
    {
        $site = $this->siteFromFixture();
        $page = $site->findPage('/original/');
        $this->assertInstanceOf(Page::class, $page);

        $page->set('slug', 'about');

        $invalidValueException = $this->captureException(InvalidValueException::class, $page->save(...));

        $this->assertSame('alreadyExists', $invalidValueException->getIdentifier());
        $this->assertDirectoryExists($site->contentPath() . '/original');
    }

    public function testPagesCannotBeMovedWithTheSameRouteOfAnotherPage(): void
    {
        $site = $this->siteFromFixture();
        // A numbered copy of the page under the new parent has a different directory name, but the same route
        FileSystem::copyDirectory($site->contentPath() . '/parent/child', $site->contentPath() . '/blog/1-child');
        $page = $site->findPage('/parent/child/');
        $this->assertInstanceOf(Page::class, $page);

        $page->set('parent', '/blog/');

        $invalidValueException = $this->captureException(InvalidValueException::class, $page->save(...));

        $this->assertSame('alreadyExists', $invalidValueException->getIdentifier());
        $this->assertDirectoryExists($site->contentPath() . '/parent/child');
        $this->assertDirectoryDoesNotExist($site->contentPath() . '/blog/child');
    }

    public function testPagesCannotBeMovedAndRenamedWithTheRouteOfAnotherPage(): void
    {
        $site = $this->siteFromFixture();
        FileSystem::moveDirectory($site->contentPath() . '/blog/hello-world', $site->contentPath() . '/blog/1-hello-world');
        $page = $site->findPage('/parent/child/');
        $this->assertInstanceOf(Page::class, $page);

        // The slug is set first, when it is still unique under the previous parent
        $page->setMultiple(['slug' => 'hello-world', 'parent' => '/blog/']);

        $invalidValueException = $this->captureException(InvalidValueException::class, $page->save(...));

        $this->assertSame('alreadyExists', $invalidValueException->getIdentifier());
        $this->assertDirectoryExists($site->contentPath() . '/parent/child');
        $this->assertDirectoryDoesNotExist($site->contentPath() . '/blog/hello-world');
    }

    public function testPagesCanBeRenamedWithTheSlugOfAPageUnderThePreviousParent(): void
    {
        $site = $this->siteFromFixture();
        $page = $site->findPage('/original/');
        $this->assertInstanceOf(Page::class, $page);

        $page->setMultiple(['slug' => 'about', 'parent' => '/blog/']);
        $page->save();

        $this->assertSame('/blog/about/', $page->route());
        $this->assertDirectoryExists($site->contentPath() . '/blog/about');
        $this->assertDirectoryExists($site->contentPath() . '/about');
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
        $previousPath = (string) $page->contentPath();

        $page->set('slug', 'renamed');
        $page->set('title', 'After');
        $page->set('content', 'After content');
        $page->save();

        // The files of the page are moved with it
        $this->assertDirectoryDoesNotExist($previousPath);
        $this->assertFileExists($page->contentPath() . 'image.svg');

        $this->assertSame('renamed', $page->slug());
        $this->assertSame('After', $page->title());
        $this->assertSame('After content', trim((string) $page->contentFile()?->content()));
        $this->assertDirectoryExists((string) $page->contentPath());
        $this->assertFileExists((string) $page->contentFile()?->path());
    }

    public function testPagesWithUnquotedPublishDatesCanBeSaved(): void
    {
        $site = $this->siteFromFiles(['blog/20180615-post/post.md' => "---\ntitle: Post\npublishDate: 2018-06-15\n---\n"]);
        $page = $this->pageAt($site, '/blog/post/');

        $page->set('title', 'After');
        $page->save();

        $this->assertSame(20180615, $page->num());
        $this->assertSame('After', $page->title());
    }

    public function testPagesAreSavedAlsoIfAValueNotModifiedIsNotValid(): void
    {
        $page = $this->pageWithInvalidDate();

        $page->set('num', 3);
        $page->save();

        $this->assertStringEndsWith('/3-about/', (string) $page->contentPath());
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
            $page->save();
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
        $site = $this->siteFromFixture();
        $page = new Page(['site' => $site, 'parent' => $site, 'slug' => 'new', 'title' => 'New', 'publishDate' => 'not a date'], $this->app);

        $this->expectException(ValidationException::class);

        $page->save();
    }

    public function testNewPagesDoNotContainTheMissingValues(): void
    {
        $site = $this->siteFromFixture();
        $page = new Page(['site' => $site, 'parent' => $site, 'slug' => 'new', 'title' => 'New'], $this->app);
        $page->save();

        $this->assertSame(['published' => true, 'title' => 'New'], $page->contentFile()?->frontmatter());
    }

    public function testInitialValuesAreComputedOnlyWhenThePageIsCreated(): void
    {
        $site = $this->siteFromFixture();

        $page = new Page(['site' => $site, 'parent' => $site, 'slug' => 'new', 'title' => 'New'], $this->app);
        $this->useScheme($page, [], $fields = [
            'title'    => ['type' => 'text'],
            'subtitle' => ['type' => 'text', 'default@' => 'page.title'],
            'note'     => ['type' => 'text', 'default@' => 'page.title'],
        ]);
        $page->set('note', '');

        $this->assertSame('New', $page->get('subtitle'));
        $page->save();
        $this->assertSame('New', $page->contentFile()?->frontmatter()['subtitle']);
        $this->assertArrayNotHasKey('note', $page->contentFile()->frontmatter());

        // The value does not change with the data it was computed from
        $page = $this->pageAt($site, '/new/');
        $this->useScheme($page, [], $fields);
        $page->set('title', 'Changed');
        $page->save();
        $this->assertSame('New', $page->contentFile()?->frontmatter()['subtitle']);
    }

    public function testDefaultValuesOfTheSchemeAreUsedForMissingValues(): void
    {
        $page = $this->temporaryPage('about');
        $this->useScheme($page, [], [
            'published'            => ['type' => 'checkbox', 'default' => false],
            'canonicalRoute'       => ['type' => 'text', 'default' => '/canonical/'],
            'metadata.description' => ['type' => 'text', 'default' => 'Description'],
        ]);

        $this->assertFalse($page->published());
        $this->assertFalse($page->isPublished());
        $this->assertSame('/canonical/', $page->canonicalRoute());
        $this->assertSame('Description', $page->metadata()->get('description')?->content());

        // The change is written also if it corresponds to the value used when the scheme has no default one
        $page->set('published', true);
        $page->save();
        $this->assertTrue($page->contentFile()?->frontmatter()['published']);
    }

    public function testUnchangedPagesAreNotWritten(): void
    {
        $page = $this->temporaryPage('about');
        $contentFile = $page->contentFile();

        $page->setMultiple($page->getMultiple(['title', 'content', 'published']));
        $page->save();

        $this->assertSame($contentFile, $page->contentFile());
    }

    public function testThePublishedStateIsAlwaysWritten(): void
    {
        $page = $this->temporaryPage('about');
        $this->assertArrayNotHasKey('published', (array) $page->contentFile()?->frontmatter());

        $page->set('title', 'Changed');
        $page->save();
        $this->assertTrue($page->contentFile()?->frontmatter()['published']);

        $page->set('published', false);
        $page->save();
        $this->assertFalse($page->contentFile()?->frontmatter()['published']);
    }

    public function testPagesWithInvalidValuesCanBeDuplicated(): void
    {
        $page = $this->pageWithInvalidDate()->duplicate(['title' => 'Copy']);

        $this->assertSame('Copy', $page->title());
        $this->assertSame('not a date', $page->contentFile()?->frontmatter()['publishDate']);
    }

    public function testValuesReadFromFieldsCanBeSetAgain(): void
    {
        $page = $this->temporaryPage('about');
        $page->set('publishDate', '2018-06-15 10:30:00');
        $page->save();

        $previousFrontmatter = $page->contentFile()?->frontmatter();
        $previousContent = $page->contentFile()?->content();

        $page->setMultiple($page->getMultiple(['title', 'content', 'publishDate', 'unpublishDate', 'published', 'parent', 'template']));
        $page->save();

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
        $page->save();

        $frontmatter = $page->contentFile()?->frontmatter();
        $this->assertIsArray($frontmatter);
        $this->assertSame('After', $frontmatter['title']);
        $this->assertArrayNotHasKey('content', $frontmatter);
        $this->assertArrayNotHasKey('slug', $frontmatter);
        $this->assertArrayNotHasKey('template', $frontmatter);
        $this->assertArrayNotHasKey('parent', $frontmatter);
    }

    public function testSaveRejectsAPageWithoutAParent(): void
    {
        $site = $this->siteFromFixture();
        $page = new Page(['site' => $site], $this->app);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Unexpected missing parent');
        $page->save();
    }

    public function testSavedPagesCanBeReadAgain(): void
    {
        $page = $this->temporaryPage('about');
        $page->setMultiple([
            'slug'    => 'renamed',
            'title'   => 'Persisted title',
            'content' => 'Persisted content',
        ]);
        $page->save();
        $page = new Page(['site' => $page->site(), 'path' => $page->path()], $this->app);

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

        $page = new Page(['site' => $page->site(), 'path' => $page->path()], $this->app);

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

        FileSystem::write($file, "---\ntitle: About\npublished: false\n---\nContent\n");
        touch($file, $modifiedBefore + 1000);
        $page = new Page(['site' => $page->site(), 'path' => $page->path()], $this->app);

        $this->assertSame(Page::PAGE_STATUS_NOT_PUBLISHED, $page->status());
        $this->assertSame($modifiedBefore + 1000, $page->lastModifiedTime());
    }

    public function testDuplicateCreatesAnIndependentCopyAndDeleteRemovesIt(): void
    {
        $page = $this->temporaryPage('original');
        $duplicate = $page->duplicate(['title' => 'Copy']);

        $this->assertNotSame($page, $duplicate);
        $this->assertSame('original-copy', $duplicate->slug());
        $this->assertSame('Copy', $duplicate->title());
        $this->assertDirectoryExists((string) $duplicate->contentPath());
        $this->assertTrue($duplicate->isDeletable());

        $path = $duplicate->contentPath();
        $duplicate->delete();
        $this->assertDirectoryDoesNotExist((string) $path);
    }

    public function testSavingChangesTouchesTheSiteContent(): void
    {
        $page = $this->temporaryPage('about');
        $siteContentPath = (string) $page->site()->contentPath();
        touch($siteContentPath, time() - 3600);
        clearstatcache();

        $page->set('title', 'Changed');
        $page->save();

        clearstatcache();
        $this->assertGreaterThan(time() - 60, filemtime($siteContentPath));
    }

    public function testSavingAnUnchangedPageWritesNothing(): void
    {
        $page = $this->temporaryPage('about');
        $page->save();
        $contentFile = (string) $page->contentFile()?->path();
        $siteContentPath = (string) $page->site()->contentPath();
        touch($contentFile, $time = time() - 3600);
        touch($siteContentPath, $time);
        clearstatcache();

        $page->save();

        clearstatcache();
        $this->assertSame($time, filemtime($contentFile));
        $this->assertSame($time, filemtime($siteContentPath));
    }

    public function testNewPagesAreNumberedAfterTheirLastSibling(): void
    {
        $site = $this->siteFromFiles([
            'index/page.md'           => "---\ntitle: Home\n---\n",
            'error/page.md'           => "---\ntitle: Not found\n---\n",
            'section/page.md'         => "---\ntitle: Section\n---\n",
            'section/1-first/page.md' => "---\ntitle: First\n---\n",
            'section/3-third/page.md' => "---\ntitle: Third\n---\n",
        ]);
        $page = new Page(['site' => $site], $this->app);
        $page->setMultiple(['title' => 'New', 'slug' => 'new', 'parent' => '/section/', 'template' => 'page']);

        $page->save();

        $this->assertSame(4, $page->num());
        $this->assertDirectoryExists($site->contentPath() . '/section/4-new');
    }

    public function testDuplicateDoesNotShareMutableMetadataStateWithTheSource(): void
    {
        $page = $this->temporaryPage('about');
        $page->set('metadata', ['description' => 'Original']);
        $metadataCollection = $page->metadata();

        $duplicate = $page->duplicate();
        $duplicate->metadata()->set('description', 'Duplicate');

        $this->assertSame('Original', $metadataCollection->get('description')?->content());
        $this->assertSame('Duplicate', $duplicate->metadata()->get('description')?->content());
    }

    public function testDuplicateGetsAnIndependentDataSet(): void
    {
        $page = $this->temporaryPage('original');
        $originalTitle = $page->title();
        $duplicate = $page->duplicate();

        $this->assertSame($originalTitle, $duplicate->title());

        $duplicate->set('title', 'Duplicate');
        $page->set('published', false);

        $this->assertSame($originalTitle, $page->title());
        $this->assertSame('Duplicate', $duplicate->title());
        $this->assertTrue($duplicate->get('published', true));
    }

    public function testDuplicateFillsTheFirstAvailableCopySlug(): void
    {
        $page = $this->temporaryPage('original');
        $first = $page->duplicate();
        $second = $page->duplicate();
        $first->delete();
        $third = $page->duplicate();

        $this->assertSame('original-copy', $third->slug());
        $this->assertSame($third->contentPath(), $first->contentPath());
        $this->assertSame('original-copy-2', $second->slug());
    }

    public function testDeleteCanRemoveOnlyTheCurrentLanguageOrAllLanguages(): void
    {
        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'localized') . '/';
        $page = new Page(['site' => $site, 'path' => $path, 'language' => 'it'], $this->app);

        $page->delete();
        $this->assertFileExists($path . 'page.en.md');
        $this->assertFileDoesNotExist($path . 'page.it.md');

        $page->delete(allLanguages: true);
        $this->assertDirectoryDoesNotExist($path);
    }

    public function testPageWithChildrenCannotBeDuplicatedOrDeleted(): void
    {
        $site = $this->siteFromFixture();
        $page = $this->temporaryPage('parent', site: $site);
        $this->temporaryPage('parent/child', site: $site);

        $this->assertFalse($page->isDuplicable());
        $this->assertFalse($page->isDeletable());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Cannot delete a non-deletable page');
        $page->delete();
    }

    public function testFilesAndMediaCollectionsAreConsistent(): void
    {
        $page = $this->temporaryPage('about');
        $config = $this->app->config();
        $pagesPath = $config->getString('system.pages.path');
        $config->set('system.pages.path', TESTS_TMP_PATH);
        try {
            $page = new Page(['site' => $page->site(), 'path' => $page->path()], $this->app);

            $this->assertCount(3, $page->files());
            $this->assertCount(1, $page->images());
            $this->assertCount(1, $page->videos());
            $this->assertCount(1, $page->audios());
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

    public function testContentAndFilePredicatesAreCoherent(): void
    {
        $page = $this->temporaryPage('about');

        $this->assertTrue($page->hasContentFile());
        $this->assertFalse($page->isSite());
        $this->assertTrue($page->hasParent());
        $this->assertFalse($page->hasChildren());
        $this->assertFalse($page->hasDescendants());
        $this->assertTrue($page->hasSiblings());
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

        $page->save();
        $duplicate = $page->duplicate();
        $duplicate->delete();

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

    public function testPagesWithoutANumberAreListedButNotOrderable(): void
    {
        $page = $this->fixturePage('/about');

        $this->assertNull($page->num());
        $this->assertTrue($page->get('listed'));
        $this->assertFalse($page->isOrderable());
    }

    public function testNumberedPagesAreListedAndOrderable(): void
    {
        $page = $this->temporaryPage('1-numbered', $this->siteFromFixture(__DIR__ . '/Fixtures/numbered-site'));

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
        $site = $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'localized') . '/';

        $page = $site->retrievePage($path, 'it');
        $this->assertSame('it', $page->language()?->code());
        $this->assertSame($page, $site->retrievePage($path));
        $this->assertSame($page, $site->retrievePage($path, 'it'));

        $englishPage = $site->retrievePage($path, 'en');
        $this->assertSame('en', $englishPage->language()?->code());
        $this->assertSame('English', $englishPage->title());

        // The page is the one found from now on, so that it is the same also among its siblings
        $this->assertSame($englishPage, $site->retrievePage($path));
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
        $page->save();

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

    public function testSiteOfAPageCannotBeChanged(): void
    {
        $page = $this->temporaryPage('about');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Site already set for the page');
        $page->setSite($this->fixtureSite);
    }

    public function testPagesWithChildrenAreNotDuplicated(): void
    {
        $site = $this->siteFromFixture();
        $page = $this->temporaryPage('parent', site: $site);
        $this->temporaryPage('parent/child', site: $site);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Cannot duplicate a non-duplicable page');
        $page->duplicate();
    }

    public function testModificationTimeComesFromTheContentFileOrTheDirectory(): void
    {
        $page = $this->temporaryPage('directory-only');

        $this->assertNull(new Page(['site' => $this->fixtureSite], $this->app)->lastModifiedTime());
        $this->assertSame(FileSystem::lastModifiedTime((string) $page->path()), $page->lastModifiedTime());
    }

    public function testResponseStatusIsReadFromItsCode(): void
    {
        $page = $this->pageAt($this->siteFromFiles([
            'index/page.md' => "---\ntitle: Home\n---\n",
            'error/page.md' => "---\ntitle: Error\n---\n",
            'about/page.md' => "---\ntitle: About\nresponseStatus: 503\n---\n",
        ]), '/about/');

        $this->assertSame(ResponseStatus::ServiceUnavailable, $page->responseStatus());
    }

    public function testErrorPagesWithoutContentAreNotFound(): void
    {
        $page = $this->pageAt($this->siteFromFiles(['index/page.md' => "---\ntitle: Home\n---\n", 'error/.keep' => '']), '/error/');

        $this->assertSame(ResponseStatus::NotFound, $page->responseStatus());
    }

    public function testInvalidContentFilesAreIgnored(): void
    {
        $page = $this->pageAt($this->siteFromFiles(['about/page.md' => 'No front matter']), '/about/');

        $this->assertNull($page->contentFile());
    }

    public function testMetadataFilesAreNotFilesOfThePage(): void
    {
        $page = $this->temporaryPage('about');
        FileSystem::write($page->path() . 'image.svg.meta.yaml', "alt: Image\n");
        $config = $this->app->config();
        $pagesPath = $config->getString('system.pages.path');
        $config->set('system.pages.path', TESTS_TMP_PATH);

        try {
            $page = new Page(['site' => $page->site(), 'path' => $page->path()], $this->app);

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
        $page->save('xx');
    }

    public function testPagesAreSavedInTheGivenLanguage(): void
    {
        $page = $this->temporaryPage('about');

        $page->set('title', 'About us');
        $page->save('en');

        $this->assertFileExists($page->contentPath() . 'page.en.md');
    }

    public function testUnchangedPagesAreSavedInAnotherLanguage(): void
    {
        $site = $this->siteFromFixture();
        new ReflectionProperty(Site::class, 'languages')->setValue($site, new Languages(['available' => ['en', 'it'], 'default' => 'en']));
        $path = FileSystem::joinPaths((string) $site->contentPath(), 'localized') . '/';
        FileSystem::delete($path . 'page.it.md');

        $page = new Page(['site' => $site, 'path' => $path, 'language' => 'en'], $this->app);
        $page->save('it');

        $this->assertFileExists($path . 'page.it.md');
    }

    public function testChangingTheTemplateReplacesTheContentFile(): void
    {
        $page = $this->temporaryPage('about');
        $path = (string) $page->contentPath();

        $page->set('template', 'default');
        $page->save();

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

    public function testChildrenAreSortedAsDefinedByTheScheme(): void
    {
        $site = $this->siteFromFiles([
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
        touch($site->contentPath() . '/blog/undated/post.md', (int) mktime(12, 0, 0, 3, 4, 2024));
        touch($site->contentPath() . '/blog/unparsable/post.md', (int) mktime(12, 0, 0, 3, 4, 2023));

        $blog = $this->pageAt($site, '/blog/');

        $this->assertTrue($blog->hasSortedChildren());
        $this->assertFalse($blog->hasOrderableChildren());
        $this->assertSame(['new', 'old', 'first', 'undated', 'unparsable', 'ancient'], $this->childrenSlugs($blog));
        $this->assertSame('new', $this->pageAt($site, '/blog/old/')->previousSibling()?->slug());
        $this->assertSame('first', $this->pageAt($site, '/blog/old/')->nextSibling()?->slug());
    }

    public function testSortedPagesAreNotNumberedAndKeepTheirDirectoryIfThePublishDateChanges(): void
    {
        $site = $this->siteFromFiles([
            'index/page.md'             => "---\ntitle: Home\n---\n",
            'error/page.md'             => "---\ntitle: Not found\n---\n",
            'blog/blog.md'              => "---\ntitle: Blog\n---\n",
            'blog/20240506-old/post.md' => "---\ntitle: Old\npublishDate: '2024-05-06'\n---\n",
        ]);

        $old = $this->pageAt($site, '/blog/old/');
        $old->set('publishDate', '2025-01-01');
        $old->save();
        $this->assertDirectoryExists($site->contentPath() . '/blog/20240506-old');
        $this->assertFalse($old->isOrderable());

        $page = new Page(['site' => $site], $this->app);
        $page->setMultiple(['title' => 'New', 'slug' => 'new', 'parent' => '/blog/', 'template' => 'post']);
        $page->save();
        $this->assertNull($page->num());
        $this->assertDirectoryExists($site->contentPath() . '/blog/new');
        $this->assertTrue($page->get('listed'));
        $this->assertSame(['published' => true, 'title' => 'New'], $page->contentFile()?->frontmatter());

        $duplicate = $old->duplicate();
        $this->assertDirectoryExists($site->contentPath() . '/blog/old-copy');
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
        $this->expectExceptionMessageIsOrContains('Invalid direction for the option "children.sort.title"');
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

        $this->assertSame($metadataCollection, $page->metadata());
    }

    public function testUnpublishDateArraysAreRejected(): void
    {
        $page = $this->pageAt($this->siteFromFiles(['about/page.md' => "---\ntitle: About\nunpublishDate:\n  - 2000-01-01\n---\n"]), '/about/');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid unpublish date');
        $page->status();
    }

    public function testPagesWithoutAPathHaveNoRelatives(): void
    {
        $page = new Page(['site' => $this->fixtureSite], $this->app);

        $this->assertCount(0, $page->children());
        $this->assertCount(0, $page->descendants());
        $this->assertSame([$page], $page->inclusiveSiblings()->values());
    }

    public function testUrisCanIncludeALanguage(): void
    {
        $page = $this->fixturePage('/about');

        $this->assertStringEndsWith('/it/about/', $page->uri(includeLanguage: 'it'));
    }

    private function fixturePage(string $route): Page
    {
        $page = $this->fixtureSite->findPage($route);

        return $page ?? $this->fail(sprintf('Fixture page %s was not found', $route));
    }

    private function pageWithInvalidDate(): Page
    {
        return $this->pageAt($this->siteFromFiles([
            'index/page.md' => "---\ntitle: Home\n---\n",
            'error/page.md' => "---\ntitle: Error\n---\n",
            'about/page.md' => "---\ntitle: About\npublishDate: not a date\n---\n",
        ]), '/about/');
    }

    private function temporaryPage(string $relativePath, ?Site $site = null): Page
    {
        $site ??= $this->siteFromFixture();
        $path = FileSystem::joinPaths((string) $site->contentPath(), trim($relativePath, '/')) . '/';
        FileSystem::assertExists($path);

        return new Page(['site' => $site, 'path' => $path], $this->app);
    }

    /**
     * Get a page having three children and a scheme with the given options
     *
     * @param array<string, mixed> $options
     */
    private function sectionWithScheme(array $options): Page
    {
        $page = $this->pageAt($this->siteFromFiles([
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
}
