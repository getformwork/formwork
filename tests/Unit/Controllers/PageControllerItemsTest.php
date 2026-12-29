<?php

namespace Formwork\Tests\Unit\Controllers;

use Formwork\App;
use Formwork\Content\ContentTypes;
use Formwork\Controllers\PageController;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Requests to the pages which display the items of a content type
 */
#[CoversClass(PageController::class)]
#[CoversClass(ContentTypes::class)]
#[CoversClass(Schemes::class)]
#[UsesApplication]
final class PageControllerItemsTest extends TestCase
{
    /**
     * Files added to the site
     */
    private const array FILES = [
        '/site/schemes/content/events.yaml'      => "title: Events\noptions:\n    sort: { date: desc }\nfields:\n    title: { type: text, required: true }\n    date: { type: date }\n",
        '/site/content/events/v1.2-release.yaml' => "title: Release party\ndate: '2026-12-31'\n",
        '/site/content/events/concert.yaml'      => "title: Concert\ndate: '2026-12-24'\n",
        '/site/content/pages/9-events/events.md' => "---\ntitle: Events\n---\n",
        '/site/schemes/pages/events.yaml'        => "title: Events page\nextend: pages.page\n",
        '/site/templates/events.php'             => "<?php foreach (\$site->content('events')->all() as \$event): ?>\n<li><?= \$event->title() ?> <?= \$event->date()->format('D MMMM') ?></li>\n<?php endforeach ?>\n",
    ];

    private string $rootPath;

    private string $systemConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rootPath = App::instance()->rootPath();
        $this->systemConfig = FileSystem::read($this->rootPath . '/site/config/system.yaml');

        foreach (self::FILES as $file => $content) {
            if (!FileSystem::isDirectory(dirname($this->rootPath . $file), assertExists: false)) {
                FileSystem::createDirectory(dirname($this->rootPath . $file), recursive: true);
            }

            FileSystem::write($this->rootPath . $file, $content);
        }
    }

    protected function tearDown(): void
    {
        foreach (['/site/schemes/content', '/site/content/events', '/site/content/pages/9-events', '/cache/pages'] as $directory) {
            if (FileSystem::isDirectory($this->rootPath . $directory, assertExists: false)) {
                FileSystem::deleteDirectory($this->rootPath . $directory, recursive: true);
            }
        }

        foreach (array_keys(self::FILES) as $file) {
            if (FileSystem::exists($this->rootPath . $file)) {
                FileSystem::delete($this->rootPath . $file);
            }
        }

        FileSystem::write($this->rootPath . '/site/config/system.yaml', $this->systemConfig);

        App::instance()->unload();
        App::instance()->load();

        parent::tearDown();
    }

    public function testItemsAreListedInThePages(): void
    {
        $response = $this->request('/events/');

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertSame(
            "<li>Release party 31 December</li>\n<li>Concert 24 December</li>\n",
            $response->content(),
        );
    }

    public function testItemsHaveNoRoutes(): void
    {
        $response = $this->request('/events/concert/');

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertStringNotContainsString('Concert', $response->content());
    }

    public function testCachedPagesAreRenderedAgainWhenTheItemsChange(): void
    {
        FileSystem::write($this->rootPath . '/site/config/system.yaml', $this->systemConfig . "cache:\n    stores:\n        pages:\n            enabled: true\n");

        $this->request('/events/');
        $this->request('/events/');
        $this->assertNull(App::instance()->site()->currentPage());

        FileSystem::write($this->rootPath . '/site/content/events/concert.yaml', "title: Changed\ndate: '2026-12-24'\n");
        // Changes in the same second the page is cached are not detected
        touch($this->rootPath . '/site/content/events/concert.yaml', time() + 10);

        $this->assertStringContainsString('Changed', $this->request('/events/')->content());
    }

    private function request(string $uri): Response
    {
        return App::instance()->handle(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '203.0.113.7']));
    }
}
