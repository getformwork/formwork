<?php

namespace Formwork\Tests\Unit\Controllers;

use Formwork\App;
use Formwork\Content\Item;
use Formwork\Content\Items;
use Formwork\Controllers\ItemsController;
use Formwork\Http\FileResponse;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Requests to a site with a content type defined only by a scheme, without any code
 */
#[CoversClass(ItemsController::class)]
#[UsesApplication]
final class ItemsControllerTest extends TestCase
{
    /**
     * Files added to the site
     */
    private const array FILES = [
        '/site/schemes/content/events.yaml'        => "title: Events\noptions:\n    sort: { date: desc }\n    route: /events/{id}/\n    template: event\nfields:\n    title: { type: text, required: true }\n    date: { type: date }\n    text: { type: markdown }\n    poster: { type: image }\n",
        '/site/schemes/content/notes.yaml'         => "title: Notes\noptions: { store: json }\nfields:\n    title: { type: text }\n",
        '/site/content/events/v1.2-release.yaml'   => "title: Release party\ndate: '2026-12-31'\ntext: '**Welcome**'\nposter: poster.svg\n",
        '/site/content/events/concert.yaml'        => "title: Concert\ndate: '2026-12-24'\n",
        '/site/content/events/cancelled.yaml'      => "title: Cancelled\ndate: '2026-12-25'\n",
        '/site/content/notes/first.json'           => '{"title": "First"}',
        '/site/content/pages/9-events/events.md'   => "---\ntitle: Events\n---\n",
        '/site/content/pages/9-events/diagram.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
        '/site/files/poster.svg'                   => '<svg xmlns="http://www.w3.org/2000/svg"/>',
        '/site/schemes/pages/events.yaml'          => "title: Events page\nextend: pages.page\n",
        '/site/templates/events.php'               => "<?php foreach (\$site->content('events')->all() as \$event): ?>\n<a href=\"<?= \$event->uri() ?>\"><?= \$event->title() ?> <?= \$event->date()->format('D MMMM') ?></a>\n<?php endforeach ?>\n",
        '/site/templates/event.php'                => "<h1><?= \$item->title() ?></h1><?= \$item->text() ?><?= \$item->poster()?->uri() ?><?= \$app->currentPage() === \$item ? 'current' : '' ?>",
        '/site/templates/controllers/event.php'    => "<?php\nif (\$item->id() === 'cancelled') {\n    \$app->setCurrentPage(\$site->pages()->error());\n}\nreturn [];\n",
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
        foreach (['/site/schemes/content', '/site/content/events', '/site/content/notes', '/site/content/pages/9-events', '/cache/pages'] as $directory) {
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
            "<a href=\"/events/v1.2-release\">Release party 31 December</a>\n<a href=\"/events/cancelled/\">Cancelled 25 December</a>\n<a href=\"/events/concert/\">Concert 24 December</a>\n",
            $response->content(),
        );
    }

    public function testItemsHaveTheirOwnPages(): void
    {
        $response = $this->request('/events/v1.2-release/');

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertStringContainsString('<h1>Release party</h1>', $response->content());
        $this->assertStringContainsString('<strong>Welcome</strong>', $response->content());
        $this->assertStringContainsString('/files/poster.svg', $response->content());
        $this->assertStringEndsWith('current', $response->content());
        $this->assertInstanceOf(Item::class, App::instance()->currentPage());

        // The template is not one of those the pages can have
        $this->assertTrue(App::instance()->templates()->has('events'));
        $this->assertFalse(App::instance()->templates()->has('event'));
    }

    public function testMissingItemsLeaveTheRouteToThePages(): void
    {
        $this->assertSame(ResponseStatus::NotFound, $this->request('/events/missing/')->status());
        $this->assertInstanceOf(FileResponse::class, $this->request('/events/diagram.svg'));
    }

    public function testControllersCanDisplayTheErrorPage(): void
    {
        $response = $this->request('/events/cancelled/');

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertStringContainsString('Page Not Found', $response->content());
    }

    public function testItemsWithoutARouteHaveNoPages(): void
    {
        $this->request('/');

        $notes = App::instance()->site()->content('notes');
        $this->assertInstanceOf(Items::class, $notes);
        $this->assertSame('First', $notes->find('first')?->get('title'));
        $this->assertNull($notes->find('first')->route());
        $this->assertNull($notes->find('first')->uri());
        $this->assertSame(ResponseStatus::NotFound, $this->request('/notes/first/')->status());
    }

    public function testItemsAreNotDisplayedDuringMaintenance(): void
    {
        $file = $this->rootPath . '/site/config/site.yaml';
        $config = FileSystem::read($file);
        FileSystem::write($file, $config . "maintenance:\n    enabled: true\n");

        try {
            $response = $this->request('/events/concert/');
            $this->assertSame(ResponseStatus::ServiceUnavailable, $response->status());
            $this->assertStringNotContainsString('Concert', $response->content());
        } finally {
            FileSystem::write($file, $config);
        }
    }

    public function testCachedPagesAreRenderedAgainWhenTheItemsChange(): void
    {
        FileSystem::write($this->rootPath . '/site/config/system.yaml', $this->systemConfig . "cache:\n    stores:\n        pages:\n            enabled: true\n");

        $this->request('/events/');
        $this->request('/events/');
        $this->assertNull(App::instance()->currentPage());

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
