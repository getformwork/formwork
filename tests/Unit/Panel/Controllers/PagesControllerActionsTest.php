<?php

namespace Formwork\Tests\Unit\Panel\Controllers;

use Formwork\App;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Files\FileUploader;
use Formwork\Languages\Languages;
use Formwork\Pages\Page;
use Formwork\Pages\Pages;
use Formwork\Panel\ContentHistory\ContentHistory;
use Formwork\Panel\ContentHistory\ContentHistoryEvent;
use Formwork\Panel\ContentHistory\ContentHistoryItem;
use Formwork\Panel\Controllers\PagesController;
use Formwork\Panel\Modals\Modal;
use Formwork\Panel\Modals\Modals;
use Formwork\Parsers\Json;
use Formwork\Schemes\SchemeFactory;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\BuildsPages;
use Formwork\Tests\Unit\Panel\BuildsPanelControllers;
use Formwork\Tests\Unit\Panel\BuildsUploads;
use Formwork\Tests\Unit\Users\BuildsPasswordHashes;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\User;
use Formwork\Users\UserFactory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

#[CoversClass(PagesController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PagesControllerActionsTest extends TestCase
{
    use BuildsPages;
    use BuildsPanelControllers;
    use BuildsUploads;
    use BuildsPasswordHashes;

    private string $pagesPath;

    private Pages $pages;

    protected function setUp(): void
    {
        parent::setUp();

        $app = App::instance();

        // `FieldFactory` is registered lazily by the schemes service loader
        $app->getService(Schemes::class);

        // Each test works on its own copy of the pages, so that they can be changed freely
        $this->pagesPath = TESTS_TMP_PATH . '/pages';
        FileSystem::copyDirectory($app->config()->getString('system.pages.path'), $this->pagesPath);

        $this->pages = $this->pagesFromPath($this->pagesPath);
    }

    protected function tearDown(): void
    {
        $this->closePanelSession();
        parent::tearDown();
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed>  $setup    Request `input`, `server`, `query` and kinds of `uploads`
     * @param array<string, mixed>  $expected
     * @param array<string, bool>   $dirs     Whether the directories (relative to the pages) must exist after the action
     */
    #[DataProvider('actionOutcomeProvider')]
    public function testActionsRespondAsExpected(string $action, array $params, array $setup, array $expected, array $dirs = []): void
    {
        $before = $this->pageDirectories();

        $controller = $this->controller(
            input: $setup['input'] ?? [],
            server: $setup['server'] ?? [],
            query: $setup['query'] ?? [],
            files: $setup['uploads'] ?? [] ? ['files' => $this->uploadedFiles($setup['uploads'])] : [],
        );

        $this->assertOutcome($expected, $this->call($controller, $action, $params));

        foreach ($dirs as $dir => $exists) {
            $exists ? $this->assertDirectoryExists($this->pagesPath . '/' . $dir) : $this->assertDirectoryDoesNotExist($this->pagesPath . '/' . $dir);
        }

        if ($dirs === [] && ($expected['notices'] ?? null) === ['error']) {
            $this->assertSame($before, $this->pageDirectories());
        }
    }

    /**
     * @return iterable<string, array<mixed>>
     */
    public static function actionOutcomeProvider(): iterable
    {
        $post = ['REQUEST_METHOD' => 'POST'];
        $ajax = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
        $reorder = static fn(array $input): array => ['input' => $input];
        $error = ['notices' => ['error']];

        yield 'index redirects to the tree' => ['index', [], [], ['to' => 'panel.pages.tree']];
        yield 'tree of the site' => ['tree', [], [], ['status' => 200]];
        yield 'tree of an unknown page' => ['tree', ['page' => 'missing'], [], ['status' => 404]];
        yield 'tree of a page without children' => ['tree', ['page' => 'about'], [], ['status' => 404]];
        yield 'creation of an invalid page' => ['create', [], ['input' => ['newPageModal' => ['title' => '']], 'server' => $post], $error];
        yield 'creation of an existing page' => ['create', [], ['input' => ['newPageModal' => ['title' => 'About', 'slug' => 'about', 'parent' => '', 'template' => 'default']], 'server' => $post], $error];
        yield 'creation with an invalid slug' => ['create', [], ['input' => ['newPageModal' => ['title' => 'New', 'slug' => 'Not valid!', 'parent' => '', 'template' => 'default']], 'server' => $post], $error];
        yield 'duplication of an unknown page' => ['duplicate', ['page' => 'missing'], [], $error];
        yield 'duplication of a page with children' => ['duplicate', ['page' => 'blog'], ['server' => $post], $error];
        yield 'duplication with an existing slug' => ['duplicate', ['page' => 'about'], ['input' => ['duplicatePageModal' => ['title' => 'Blog', 'slug' => 'blog']], 'server' => $post], $error];
        yield 'duplication with an invalid title' => ['duplicate', ['page' => 'about'], ['input' => ['duplicatePageModal' => ['title' => '']], 'server' => $post], $error];
        yield 'edit of an unknown page' => ['edit', ['page' => 'missing'], [], $error];
        yield 'edit of a page whose siblings are reversed' => ['edit', ['page' => 'blog/second'], ['server' => ['REQUEST_METHOD' => 'GET']], ['status' => 200]];
        yield 'edit in a language of a site with only one language' => ['edit', ['page' => 'about', 'language' => 'it'], [], ['to' => 'panel.pages.edit', 'notices' => []]];
        yield 'preview of an unknown page' => ['preview', ['page' => 'missing'], [], $error];
        yield 'delete' => ['delete', ['page' => 'about'], [], ['notices' => ['success']], ['about' => false, 'blog' => true]];
        yield 'delete with a script request' => ['delete', ['page' => 'about'], ['server' => $ajax], ['status' => 200], ['about' => false]];
        yield 'delete of a page that cannot be deleted' => ['delete', ['page' => 'error'], ['server' => $ajax], ['status' => 500], ['error' => true]];
        yield 'delete of a page that cannot be deleted without a script request' => ['delete', ['page' => 'blog'], [], $error, ['blog' => true]];
        yield 'delete of an unknown page' => ['delete', ['page' => 'missing'], [], $error];
        yield 'delete in an unavailable language without a script request' => ['delete', ['page' => 'about', 'language' => 'xx'], [], $error, ['about' => true]];
        yield 'delete of an unknown page with a script request' => ['delete', ['page' => 'missing'], ['server' => $ajax], ['status' => 500]];
        yield 'delete in an unavailable language' => ['delete', ['page' => 'about', 'language' => 'xx'], ['server' => $ajax], ['status' => 500], ['about' => true]];
        yield 'reorder without parameters' => ['reorder', [], $reorder([]), ['status' => 400]];
        yield 'reorder without the order' => ['reorder', [], $reorder(['parent' => '']), ['status' => 400]];
        yield 'reorder without the parent' => ['reorder', [], $reorder(['order' => '["/blog/", "/about/"]']), ['status' => 400]];
        yield 'reorder with an order that is not valid JSON' => ['reorder', [], $reorder(['order' => '/blog/', 'parent' => '']), ['status' => 500, 'json' => ['status' => 'error']]];
        yield 'reorder in a page without children' => ['reorder', [], $reorder(['order' => '["/blog/", "/about/"]', 'parent' => 'about']), ['status' => 500]];
        yield 'upload to an unknown page' => ['upload', ['page' => 'missing'], [], ['status' => 500]];
        yield 'upload without files' => ['upload', ['page' => 'about'], ['server' => $post], ['status' => 500]];
        yield 'upload of an empty file field' => ['upload', ['page' => 'about'], ['server' => $post, 'uploads' => [UPLOAD_ERR_NO_FILE]], ['status' => 500]];

        foreach (self::uploadErrorProvider() as $name => [$error]) {
            yield "upload of a file failing with a PHP error ($name)" => ['upload', ['page' => 'about'], ['server' => $post, 'uploads' => [$error]], ['status' => 500, 'json' => ['status' => 'error']], ['about' => true]];
        }
    }

    /**
     * @param array<string, mixed> $setup
     */
    #[DataProvider('failingActionProvider')]
    public function testFailingActionsReturnAnErrorResponse(string $action, array $setup): void
    {
        $controller = fn(): PagesController => $this->controller(input: $setup['input'] ?? [], server: ['REQUEST_METHOD' => 'POST'], files: isset($setup['uploads']) ? ['files' => $this->uploadedFiles($setup['uploads'])] : []);

        if ($setup['twice'] ?? false) {
            $this->call($controller(), $action, ['page' => 'about']);
        }

        $this->assertOutcome(['status' => 500], $this->call($controller(), $action, ['page' => 'about']));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function failingActionProvider(): iterable
    {
        yield 'reorder in an unknown parent' => ['reorder', ['input' => ['order' => '["/blog/", "/about/"]', 'parent' => 'missing']]];
        yield 'upload of a file of a disallowed type' => ['upload', ['uploads' => ['text']]];
        yield 'upload of a file with an existing name' => ['upload', ['uploads' => ['png'], 'twice' => true]];
    }

    public function testEditorOpensTheNewPageModalOnRequest(): void
    {
        $modal = $this->createMock(Modal::class);
        $modal->expects($this->once())->method('open')->with(true);

        $modals = $this->createStub(Modals::class);
        $modals->method('get')->willReturn($modal);

        $this->call($this->controller(services: [Modals::class => $modals], server: ['REQUEST_METHOD' => 'GET'], query: ['createNew' => '']), 'edit', ['page' => 'about']);
    }

    public function testInvalidPagesAreNotSaved(): void
    {
        $content = (string) $this->pages->find('about')?->contentFile()?->path();
        $original = FileSystem::read($content);

        $response = $this->call($this->controller(input: ['title' => ''], server: ['REQUEST_METHOD' => 'POST']), 'edit', ['page' => 'about']);

        $this->assertOutcome(['status' => 422, 'notices' => ['error']], $response);
        $this->assertSame($original, FileSystem::read($content));
    }

    public function testPagesCanBePreviewedWithoutChangingThem(): void
    {
        $page = $this->pages->find('about');
        $status = $page?->status();

        $response = $this->call($this->controller(input: $this->pageInput('about', ['title' => 'Preview title']), server: ['REQUEST_METHOD' => 'POST']), 'preview', ['page' => 'about']);

        $this->assertOutcome(['status' => 200], $response);
        $this->assertStringContainsString('About', $response->content());
        $this->assertSame($status, $page?->status());
    }

    public function testPagesAreEditedAndTheEditIsRecordedInTheHistory(): void
    {
        $page = $this->pages->find('about');
        $input = $this->pageInput('about', ['title' => 'About us', 'content' => 'New content']);

        $response = $this->call($this->controller(input: $input, server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'edit', ['page' => 'about']);

        $this->assertOutcome(['to' => 'panel.pages.edit', 'notices' => ['success']], $response);
        $this->assertStringContainsString('About us', FileSystem::read((string) $page?->contentFile()?->path()));

        $item = new ContentHistory((string) $page?->contentPath())->lastItem();

        $this->assertInstanceOf(ContentHistoryItem::class, $item);
        $this->assertSame('tester', $item->user());
        $this->assertSame(ContentHistoryEvent::Edited, $item->event());
    }

    public function testUnchangedPagesAreNotAddedToTheHistory(): void
    {
        $this->call($this->controller(input: $this->pageInput('about'), server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'edit', ['page' => 'about']);

        $this->assertFileDoesNotExist(($this->pages->find('about')?->contentPath() ?? '') . '/.history');
    }

    public function testPagesCannotBeMovedUnderThemselves(): void
    {
        $response = $this->call($this->controller(input: $this->pageInput('about', ['parent' => '/about/']), server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'edit', ['page' => 'about']);

        $this->assertOutcome(['to' => 'panel.pages.edit', 'notices' => ['error']], $response);
        $this->assertDirectoryDoesNotExist($this->pagesPath . '/about/about');
    }

    public function testPagesAreNotMovedIfTheParentIsMissingFromTheRequest(): void
    {
        $input = $this->pageInput('blog/first');
        unset($input['parent']);

        $response = $this->call($this->controller(input: $input, server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'edit', ['page' => 'blog/first']);

        $this->assertOutcome(['notices' => ['error']], $response);
        $this->assertSame('/blog/first/', $this->pages->find('blog/first')?->route());
        $this->assertNull($this->pages->find('first'));
    }

    public function testPagesCanBeMovedToTheFirstLevel(): void
    {
        $this->call($this->controller(input: $this->pageInput('blog/first', ['parent' => '']), server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'edit', ['page' => 'blog/first']);

        $this->assertNull($this->pages->find('blog/first'));
        $this->assertInstanceOf(Page::class, $this->pages->find('first'));
    }

    public function testPagesCanBePublishedWhileEditing(): void
    {
        $page = $this->pages->find('about');

        $this->call($this->controller(input: $this->pageInput('about', ['status' => 'draft']), server: ['REQUEST_METHOD' => 'POST'], query: ['publish' => '1'], user: $this->administrator()), 'edit', ['page' => 'about']);

        $this->assertSame('published', $page?->status());
    }

    public function testPublishedPagesWithADateInTheFutureAreScheduled(): void
    {
        $page = $this->pages->find('about');

        $this->call($this->controller(input: $this->pageInput('about', ['status' => 'draft', 'publishDate' => '2099-01-01']), server: ['REQUEST_METHOD' => 'POST'], query: ['publish' => '1'], user: $this->administrator()), 'edit', ['page' => 'about']);

        $this->assertSame('scheduled', $page?->status());
        $this->assertFalse($page->isPublished());
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('invalidEditProvider')]
    public function testPagesWithInvalidValuesAreNotChanged(array $values): void
    {
        $response = $this->call($this->controller(input: $this->pageInput('about', $values), server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'edit', ['page' => 'about']);

        $this->assertOutcome(['to' => 'panel.pages.edit', 'notices' => ['error']], $response);
        $this->assertDirectoryExists($this->pagesPath . '/about');
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidEditProvider(): iterable
    {
        yield 'route of another page' => [['parent' => '/blog/', 'slug' => 'first']];
        yield 'invalid slug' => [['slug' => 'Not valid!']];
        yield 'former value of the first level' => [['parent' => '.']];
    }

    public function testEditedPagesKeepTheNewPageModalOpen(): void
    {
        $response = $this->call($this->controller(input: $this->pageInput('about'), server: ['REQUEST_METHOD' => 'POST'], query: ['createNew' => ''], user: $this->administrator()), 'edit', ['page' => 'about']);

        $this->assertStringEndsWith('?createNew', $response->headers()->get('Location', ''));
    }

    public function testPagesCanBePreviewedWithAnotherTemplate(): void
    {
        $response = $this->call($this->controller(input: $this->pageInput('about', ['template' => 'default', 'title' => 'Changed title']), server: ['REQUEST_METHOD' => 'POST']), 'preview', ['page' => 'about']);

        $this->assertOutcome(['status' => 200], $response);
        $this->assertStringContainsString('Changed title', $response->content());
        // The page is changed only for the preview
        $this->assertFileExists($this->pagesPath . '/about/page.md');
    }

    public function testPagesCannotBePreviewedUnderAnotherParent(): void
    {
        $response = $this->call($this->controller(input: $this->pageInput('about', ['parent' => '/blog/']), server: ['REQUEST_METHOD' => 'POST']), 'preview', ['page' => 'about']);

        $this->assertOutcome(['notices' => ['error']], $response);
    }

    public function testDeletedPagesRedirectToTheReferer(): void
    {
        $referer = 'http://localhost/panel/pages/blog/tree/';

        $response = $this->call($this->controller(server: ['HTTP_REFERER' => $referer]), 'delete', ['page' => 'about']);

        $this->assertSame($referer, $response->headers()->get('Location'));
    }

    public function testDeletedPagesDoNotRedirectToTheirEditor(): void
    {
        $response = $this->call($this->controller(server: ['HTTP_REFERER' => 'http://localhost/panel/pages/about/edit/']), 'delete', ['page' => 'about']);

        $this->assertOutcome(['to' => 'panel.pages'], $response);
    }

    public function testEditorOfMultilingualSitesRedirectsToTheLanguageOfThePage(): void
    {
        $this->makeMultilingual();

        $this->assertOutcome(['to' => 'panel.pages.edit.lang'], $this->call($this->controller(), 'edit', ['page' => 'about']));
    }

    public function testEditorOfMultilingualSitesRedirectsFromUnavailableLanguages(): void
    {
        $this->makeMultilingual();

        $this->assertOutcome(['to' => 'panel.pages.edit.lang', 'notices' => ['error']], $this->call($this->controller(), 'edit', ['page' => 'about', 'language' => 'xx']));
    }

    public function testEditorOfMultilingualSitesShowsTheGivenLanguage(): void
    {
        $this->makeMultilingual();

        $this->assertOutcome(['status' => 200], $this->call($this->controller(server: ['REQUEST_METHOD' => 'GET']), 'edit', ['page' => 'about', 'language' => 'it']));
        $this->assertSame('it', (string) $this->pages->find('about')?->language());
    }

    public function testPagesEditedInALanguageRedirectToTheirLanguage(): void
    {
        $this->makeMultilingual();

        $response = $this->call($this->controller(input: [...$this->pageInput('about'), 'language' => 'it'], server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'edit', ['page' => 'about', 'language' => 'it']);

        $this->assertOutcome(['to' => 'panel.pages.edit.lang', 'notices' => ['success']], $response);
    }

    public function testNewPagesOfMultilingualSitesAreCreatedInTheDefaultLanguage(): void
    {
        $this->makeMultilingual();

        $this->call($this->controller(input: ['newPageModal' => ['title' => 'Fresh', 'slug' => 'fresh', 'parent' => '', 'template' => 'default']], server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'create');

        // The content file is named after the template and the language
        $this->assertFileExists((glob($this->pagesPath . '/*fresh', GLOB_ONLYDIR)[0] ?? '') . '/default.en.md');
    }

    public function testPagesAreDeletedOnlyInTheGivenLanguage(): void
    {
        $this->makeMultilingual();

        $this->call($this->controller(), 'delete', ['page' => 'about', 'language' => 'it']);

        $this->assertFileDoesNotExist($this->pagesPath . '/about/page.it.md');
        $this->assertFileExists($this->pagesPath . '/about/page.en.md');
    }

    public function testNewPagesAreCreatedAsDraftsAndRecordedInTheHistory(): void
    {
        $response = $this->call($this->controller(input: ['newPageModal' => ['title' => 'Fresh', 'slug' => 'fresh', 'parent' => '', 'template' => 'default']], server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'create');

        $this->assertOutcome(['to' => 'panel.pages.edit', 'notices' => ['success']], $response);

        $directory = glob($this->pagesPath . '/*fresh', GLOB_ONLYDIR)[0] ?? '';

        $this->assertStringContainsString('status: draft', FileSystem::read(glob($directory . '/*.md')[0] ?? ''));
        $this->assertTrue(new ContentHistory($directory)->isJustCreated());
    }

    public function testPagesCanBeDuplicated(): void
    {
        $response = $this->call($this->controller(input: ['duplicatePageModal' => ['title' => 'About copy', 'slug' => 'about-copy']], server: ['REQUEST_METHOD' => 'POST'], user: $this->administrator()), 'duplicate', ['page' => 'about']);

        $this->assertOutcome(['notices' => ['success']], $response);

        $directory = glob($this->pagesPath . '/*about-copy', GLOB_ONLYDIR)[0] ?? '';

        $this->assertStringContainsString('About copy', FileSystem::read(glob($directory . '/*.md')[0] ?? ''));
        $this->assertDirectoryExists($this->pagesPath . '/about');
    }

    public function testPagesAreReordered(): void
    {
        $this->numberPages();

        $response = $this->call($this->controller(input: ['order' => Json::encode(['/error/', '/blog/', '/index/', '/about/']), 'parent' => '']), 'reorder');

        $this->assertOutcome(['status' => 200], $response);
        $this->assertDirectoryExists($this->pagesPath . '/1-blog');
        $this->assertDirectoryExists($this->pagesPath . '/2-about');
        // Pages that are not orderable are left alone
        $this->assertDirectoryExists($this->pagesPath . '/error');
        $this->assertDirectoryExists($this->pagesPath . '/index');
    }

    /**
     * @param list<string> $order
     * @param list<string> $expected
     */
    #[DataProvider('reorderProvider')]
    public function testPagesAreNumberedInTheGivenOrder(array $order, array $expected): void
    {
        FileSystem::copyDirectory($this->pagesPath . '/about', $this->pagesPath . '/3-third');
        $this->numberPages();

        $response = $this->call($this->controller(input: ['order' => Json::encode([...$order, '/index/', '/error/']), 'parent' => '']), 'reorder');

        $this->assertOutcome(['status' => 200], $response);

        foreach ($expected as $directory) {
            $this->assertDirectoryExists($this->pagesPath . '/' . $directory);
        }
    }

    /**
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function reorderProvider(): iterable
    {
        yield 'a page moved up' => [['/about/', '/third/', '/blog/'], ['1-about', '2-third', '3-blog']];
        yield 'a page moved down' => [['/blog/', '/about/', '/third/'], ['1-blog', '2-about', '3-third']];
        yield 'a page moved to the end' => [['/blog/', '/third/', '/about/'], ['1-blog', '2-third', '3-about']];
    }

    /**
     * @param list<string> $order
     */
    #[DataProvider('invalidOrderProvider')]
    public function testPagesAreNotReorderedWithAnInvalidOrder(array $order): void
    {
        $this->numberPages();

        $response = $this->call($this->controller(input: ['order' => Json::encode($order), 'parent' => '']), 'reorder');

        $this->assertOutcome(['status' => 500], $response);
        $this->assertDirectoryExists($this->pagesPath . '/1-about');
        $this->assertDirectoryExists($this->pagesPath . '/2-blog');
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function invalidOrderProvider(): iterable
    {
        yield 'a missing page' => [['/blog/', '/index/', '/error/']];
        yield 'an unknown page' => [['/blog/', '/about/', '/index/', '/error/', '/missing/']];
        yield 'a page replaced by an unknown one' => [['/blog/', '/missing/', '/index/', '/error/']];
        yield 'a duplicated page' => [['/blog/', '/blog/', '/about/', '/index/', '/error/']];
    }

    public function testReversedChildrenAreNumberedFromTheLastDisplayedPage(): void
    {
        // Posts are replaced by orderable pages
        foreach (['20240101-first' => '1-first', '20240102-second' => '2-second', '20240103-third' => '3-third'] as $post => $page) {
            rename($this->pagesPath . "/blog/{$post}", $this->pagesPath . "/blog/{$page}");
            rename($this->pagesPath . "/blog/{$page}/post.md", $this->pagesPath . "/blog/{$page}/page.md");
        }

        $this->numberPages();
        $this->useBlogOptions(['children' => ['reverse' => true]]);

        $response = $this->call($this->controller(input: ['order' => Json::encode(['/blog/first/', '/blog/third/', '/blog/second/']), 'parent' => '/blog/']), 'reorder');

        $this->assertOutcome(['status' => 200], $response);
        $this->assertDirectoryExists($this->pagesPath . '/2-blog/1-second');
        $this->assertDirectoryExists($this->pagesPath . '/2-blog/2-third');
        $this->assertDirectoryExists($this->pagesPath . '/2-blog/3-first');
    }

    public function testPagesSortedByTheSchemeAreNotReordered(): void
    {
        $order = $this->pages->find('blog')?->children()->keys() ?? [];

        $response = $this->call($this->controller(input: ['order' => Json::encode(array_reverse($order)), 'parent' => '/blog/']), 'reorder');

        $this->assertOutcome(['status' => 500], $response);
    }

    public function testFilesAreUploadedToPages(): void
    {
        $content = (string) $this->pages->find('about')?->contentFile()?->path();
        touch($content, 1000);
        touch($this->pagesPath, 1000);

        $uploads = $this->uploadedFiles(['png', 'png2']);
        $response = $this->call($this->controller(server: ['REQUEST_METHOD' => 'POST'], files: ['files' => $uploads]), 'upload', ['page' => 'about']);

        $this->assertOutcome(['status' => 200], $response);
        $this->assertFileExists($this->pagesPath . '/about/photo.png');
        $this->assertFileExists($this->pagesPath . '/about/second.png');

        $data = array_values($this->outcome($response)['json']['data']);

        $this->assertSame(['photo.png', 'second.png'], array_column($data, 'name'));
        $this->assertSame(['image', 'image'], array_column($data, 'type'));
        $this->assertIsString($data[0]['html']);

        clearstatcache();
        $this->assertGreaterThan(1000, filemtime($content));
        $this->assertGreaterThan(1000, filemtime($this->pagesPath));
    }

    #[DataProvider('uploadErrorProvider')]
    public function testFailedUploadsReportTheirError(int $error, string $languageString): void
    {
        $uploads = $this->uploadedFiles([$error]);
        $response = $this->call($this->controller(server: ['REQUEST_METHOD' => 'POST'], files: ['files' => $uploads]), 'upload', ['page' => 'about']);

        $this->assertOutcome(['status' => 500, 'json' => ['message' => $this->uploadErrorText($languageString)]], $response);
    }

    public function testFailedUploadsDoNotPreventTheOtherOnes(): void
    {
        $uploads = $this->uploadedFiles([UPLOAD_ERR_INI_SIZE, 'png2']);
        $response = $this->call($this->controller(server: ['REQUEST_METHOD' => 'POST'], files: ['files' => $uploads]), 'upload', ['page' => 'about']);

        $this->assertOutcome(['status' => 200], $response);
        $this->assertFileExists($this->pagesPath . '/about/second.png');
        $this->assertFileDoesNotExist($this->pagesPath . '/about/big.png');
        $this->assertCount(1, $this->outcome($response)['json']['data']);
    }

    /**
     * Get the input of the editor of a page, as submitted by the browser
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function pageInput(string $route, array $overrides = []): array
    {
        $page = $this->pages->find($route);

        $this->assertInstanceOf(Page::class, $page);

        $input = ['slug' => $page->slug(), 'parent' => (string) $page->parent()?->route(), 'template' => $page->template()->name()];

        foreach ($page->fields() as $name => $field) {
            // The parent and the template are the ones of the page, files are not submitted by the editor
            if (in_array($name, ['parent', 'template', 'files', 'slug'], true)) {
                continue;
            }

            $value = $field->value();

            if ($value === null) {
                continue;
            }

            $input[$name] = match (true) {
                is_bool($value)   => $value ? '1' : '0',
                is_scalar($value) => (string) $value,
                default           => $value,
            };
        }

        return [...$input, ...$overrides];
    }

    /**
     * @return list<string>
     */
    private function pageDirectories(): array
    {
        $directories = [];

        foreach (FileSystem::listRecursive($this->pagesPath, FileSystem::LIST_DIRECTORIES) as $directory) {
            $directories[] = $directory;
        }

        sort($directories);

        return $directories;
    }

    /**
     * Number some pages, so that they can be reordered
     */
    private function numberPages(): void
    {
        rename($this->pagesPath . '/about', $this->pagesPath . '/1-about');
        rename($this->pagesPath . '/blog', $this->pagesPath . '/2-blog');

        $this->pages = $this->pagesFromPath($this->pagesPath);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function useBlogOptions(array $options): void
    {
        $scheme = App::instance()->getService(SchemeFactory::class)->make('pages.custom', ['title' => 'Custom', 'options' => $options, 'fields' => []]);

        new ReflectionProperty(Page::class, 'scheme')->setValue($this->pages->find('blog'), $scheme);
    }

    /**
     * Make the site available in English (the default) and Italian, with the `about` page in both languages
     */
    private function makeMultilingual(): void
    {
        rename($this->pagesPath . '/about/page.md', $this->pagesPath . '/about/page.en.md');
        FileSystem::write($this->pagesPath . '/about/page.it.md', "---\ntitle: Chi siamo\n---\n");

        TestApplication::replaceService(Languages::class, new Languages(['available' => ['en', 'it'], 'default' => 'en']));
        $this->pages = $this->pagesFromPath($this->pagesPath);
    }

    /**
     * @param array<string, object> $services
     */
    private function controller(array $services = [], mixed ...$arguments): PagesController
    {
        $fieldFactory = App::instance()->getService(FieldFactory::class);

        $modals = $this->createStub(Modals::class);
        $modals->method('get')->willReturnCallback(function (string $name) use ($fieldFactory): Modal {
            $fields = [
                'title' => ['type' => 'text', 'required' => true],
                'slug'  => ['type' => 'text', 'required' => true],
            ];

            if ($name === 'newPage') {
                $fields = [
                    'title'    => ['type' => 'text', 'required' => true],
                    'slug'     => ['type' => 'slug', 'required' => true, 'root' => 'parent'],
                    'parent'   => ['type' => 'page', 'allowSite' => true],
                    'template' => ['type' => 'text', 'required' => true],
                ];
            }

            $modal = $this->createStub(Modal::class);
            $modal->method('fields')->willReturnCallback(fn(): FieldCollection => $this->modalFields($fieldFactory, $name, $fields));

            return $modal;
        });

        return $this->makeController(
            PagesController::class,
            ...$arguments,
            services: [Pages::class => $this->pages, Modals::class => $modals, FileUploader::class => $this->uploader([$this->pagesPath], $this->pagesPath), ...$services],
        );
    }

    /**
     * @param array<string, array<string, mixed>> $fields Data of the fields by name
     */
    private function modalFields(FieldFactory $fieldFactory, string $modal, array $fields): FieldCollection
    {
        $fieldCollection = new FieldCollection();

        foreach ($fields as $name => $data) {
            $fieldCollection->set($name, $fieldFactory->make("{$modal}Modal.{$name}", $data, $fieldCollection));
        }

        return $fieldCollection;
    }

    /**
     * Create an administrator, whose name is stored in the history of the pages
     */
    private function administrator(): User
    {
        return App::instance()->getService(UserFactory::class)->make([
            'username'     => 'tester',
            'fullname'     => 'Tester',
            'email'        => 'tester@example.test',
            'role'         => 'admin',
            'language'     => 'en',
            'passwordHash' => self::hashPassword('password'),
        ]);
    }
}
