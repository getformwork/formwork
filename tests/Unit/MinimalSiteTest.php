<?php

namespace Formwork\Tests\Unit;

use Formwork\App;
use Formwork\Config\ConfigLoader;
use Formwork\CoreServiceProvider;
use Formwork\Http\Request;
use Formwork\Http\ResponseStatus;
use Formwork\Pages\PagesServiceProvider;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionProperty;

#[CoversClass(ConfigLoader::class)]
#[CoversClass(CoreServiceProvider::class)]
#[CoversClass(PagesServiceProvider::class)]
#[UsesTempDirectory]
final class MinimalSiteTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testASiteNeedsOnlyAPageAndATemplate(): void
    {
        FileSystem::createDirectory(TESTS_TMP_PATH . '/site/content/pages/index', recursive: true);
        FileSystem::createDirectory(TESTS_TMP_PATH . '/site/templates');
        FileSystem::write(TESTS_TMP_PATH . '/site/content/pages/index/page.md', "---\ntitle: Home\n---\nWelcome");
        FileSystem::write(TESTS_TMP_PATH . '/site/templates/page.php', '<?= $page->title() ?>: <?= $page->content() ?> <?= $site->users()->count() ?>');

        // The application of the tests is not used in this process
        new ReflectionProperty(App::class, 'instance')->setValue(null, null);
        $app = new App(TESTS_TMP_PATH);

        $response = $app->handle(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'HTTP_HOST' => 'localhost']));

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertStringContainsString('Home: <p>Welcome</p>', $response->content());
    }

    #[RunInSeparateProcess]
    public function testLanguagesAreRequestedWithAnyCaseAndFinalSlash(): void
    {
        FileSystem::createDirectory(TESTS_TMP_PATH . '/site/content/pages/index', recursive: true);
        FileSystem::createDirectory(TESTS_TMP_PATH . '/site/config');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/site/templates');
        FileSystem::write(TESTS_TMP_PATH . '/site/config/site.yaml', "languages:\n  available: [en, it]\n");
        FileSystem::write(TESTS_TMP_PATH . '/site/content/pages/index/page.en.md', "---\ntitle: Home\n---\n");
        FileSystem::write(TESTS_TMP_PATH . '/site/content/pages/index/page.it.md', "---\ntitle: Casa\n---\n");
        FileSystem::write(TESTS_TMP_PATH . '/site/templates/page.php', '<?= $page->title() ?>');

        foreach (['/' => 'Home', '/it/' => 'Casa', '/it' => 'Casa', '/IT/' => 'Casa', '/it?page=2' => 'Casa'] as $uri => $title) {
            new ReflectionProperty(App::class, 'instance')->setValue(null, null);

            $response = new App(TESTS_TMP_PATH)->handle(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'HTTP_HOST' => 'localhost']));

            $this->assertSame(ResponseStatus::OK, $response->status(), $uri);
            $this->assertStringContainsString($title, $response->content(), $uri);
        }
    }
}
