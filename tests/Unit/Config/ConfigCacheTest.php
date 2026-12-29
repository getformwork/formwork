<?php

namespace Formwork\Tests\Unit\Config;

use Formwork\App;
use Formwork\Config\ConfigLoader;
use Formwork\Http\Request;
use Formwork\Parsers\Yaml;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Checks the cache written when a page is requested, as there is none when PHP runs from the command line
 */
#[CoversClass(ConfigLoader::class)]
#[UsesTempDirectory]
final class ConfigCacheTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testConfigIsReadFromTheCacheUntilItsFilesChange(): void
    {
        // The constant is read from the namespace of the class before the global one
        define('Formwork\Config\PHP_SAPI', 'fpm-fcgi');

        $file = TESTS_TMP_PATH . '/site/config/site.yaml';
        $cacheFile = TESTS_TMP_PATH . '/cache/config/config.example.test.php';

        FileSystem::createDirectory(dirname($file), recursive: true);
        FileSystem::write($file, Yaml::encode(['title' => 'First', 'path' => '${%ROOT_PATH%}/files']));
        $this->setAge($file, 60);

        $this->assertSame('First', $this->title());
        $this->assertFileExists($cacheFile);

        // The content has changed, but the time of the file says it has not
        FileSystem::write($file, Yaml::encode(['title' => 'Second']));
        $this->setAge($file, 60);
        $this->assertSame('First', $this->title());

        $this->setAge($cacheFile, 120);
        $this->assertSame('Second', $this->title());
        $this->assertSame('Second', $this->title());

        FileSystem::delete(dirname($file), recursive: true);
        $this->assertNull($this->title());
    }

    private function title(): ?string
    {
        $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'HTTP_HOST' => 'example.test']);

        return new ConfigLoader($request, TESTS_TMP_PATH, dirname(__DIR__, 3), App::VERSION)->load()->get('site.title');
    }

    /**
     * Set the time of a file and of its directory as if they had been changed the given number of seconds ago
     */
    private function setAge(string $file, int $seconds): void
    {
        touch($file, time() - $seconds);
        touch(dirname($file), time() - $seconds);
        clearstatcache();
    }
}
