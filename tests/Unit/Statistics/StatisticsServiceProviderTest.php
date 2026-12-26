<?php

namespace Formwork\Tests\Unit\Statistics;

use Formwork\App;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Statistics\StatisticsServiceProvider;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(StatisticsServiceProvider::class)]
#[UsesApplication]
final class StatisticsServiceProviderTest extends TestCase
{
    private string $statisticsPath;

    /**
     * @var array<string, string> Content of the configuration files before the test
     */
    private array $configFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->statisticsPath = App::instance()->rootPath() . '/site/statistics';
        $this->deleteStatistics();
    }

    protected function tearDown(): void
    {
        foreach ($this->configFiles as $file => $content) {
            FileSystem::write($file, $content);
        }

        $this->deleteStatistics();

        if (FileSystem::isDirectory($cachePath = App::instance()->rootPath() . '/cache/pages', assertExists: false)) {
            FileSystem::deleteDirectory($cachePath, recursive: true);
        }

        App::instance()->unload();
        App::instance()->load();

        parent::tearDown();
    }

    /**
     * @param array<string, string> $config Lines added to the configuration files
     */
    #[DataProvider('requestProvider')]
    public function testOnlyTheVisitsToThePagesAreTracked(string $uri, ResponseStatus $status, bool $tracked, array $config = []): void
    {
        foreach ($config as $name => $lines) {
            $this->configure($name, $lines);
        }

        $this->assertSame($status, $this->request($uri)->status());
        $this->assertSame($tracked, FileSystem::exists($this->statisticsPath . '/visits.json'));
    }

    /**
     * @return iterable<string, array{0: string, 1: ResponseStatus, 2: bool, 3?: array<string, string>}>
     */
    public static function requestProvider(): iterable
    {
        yield 'a page' => ['/about/', ResponseStatus::OK, true];
        yield 'a missing page' => ['/missing/', ResponseStatus::NotFound, false];
        yield 'statistics disabled' => ['/about/', ResponseStatus::OK, false, ['site' => "statistics:\n    enabled: false\n"]];
        yield 'maintenance' => ['/about/', ResponseStatus::ServiceUnavailable, false, ['site' => "maintenance:\n    enabled: true\n"]];
        yield 'maintenance with a page' => ['/index/', ResponseStatus::ServiceUnavailable, false, ['site' => "maintenance:\n    enabled: true\n    page: /about/\n"]];
    }

    public function testVisitsToCachedPagesAreTracked(): void
    {
        $this->configure('system', "cache:\n    stores:\n        pages:\n            enabled: true\n");

        $response = $this->request('/about/');
        $this->deleteStatistics();

        $cachedResponse = $this->request('/about/');
        $this->assertSame($response->content(), $cachedResponse->content());
        // The page is not found nor rendered again
        $this->assertNull(App::instance()->current());
        $this->assertFileExists($this->statisticsPath . '/visits.json');
        $this->deleteStatistics();

        // Also when the browser already has the page
        $response = $this->request('/about/', ['HTTP_IF_NONE_MATCH' => (string) $response->headers()->get('ETag')]);
        $this->assertSame(ResponseStatus::NotModified, $response->status());
        $this->assertFileExists($this->statisticsPath . '/visits.json');
    }

    public function testPagesAreDisplayedEvenIfTheVisitCannotBeSaved(): void
    {
        $logFile = App::instance()->rootPath() . '/logs/formwork.log';

        // There is a file in place of the directory
        FileSystem::write($this->statisticsPath, '');

        try {
            $this->assertSame(ResponseStatus::OK, $this->request('/about/')->status());
            $this->assertStringContainsString('Cannot track the visit', FileSystem::read($logFile));
        } finally {
            FileSystem::delete($this->statisticsPath);

            if (FileSystem::exists($logFile)) {
                FileSystem::delete($logFile);
            }
        }
    }

    /**
     * @param array<string, string> $server
     */
    private function request(string $uri, array $server = []): Response
    {
        return App::instance()->handle(new Request(server: [
            'REQUEST_METHOD'  => 'GET',
            'REQUEST_URI'     => $uri,
            'SCRIPT_NAME'     => '/index.php',
            'SERVER_NAME'     => 'localhost',
            'SERVER_PORT'     => '80',
            'REMOTE_ADDR'     => '203.0.113.7',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0',
            ...$server,
        ]));
    }

    private function configure(string $name, string $lines): void
    {
        $file = App::instance()->rootPath() . "/site/config/{$name}.yaml";
        $this->configFiles[$file] = FileSystem::read($file);
        FileSystem::write($file, $this->configFiles[$file] . $lines);
    }

    private function deleteStatistics(): void
    {
        if (FileSystem::isDirectory($this->statisticsPath, assertExists: false)) {
            FileSystem::deleteDirectory($this->statisticsPath, recursive: true);
        }
    }
}
