<?php

namespace Formwork\Tests\Unit\Controllers;

use Formwork\Controllers\FilesController;
use Formwork\Http\FileResponse;
use Formwork\Http\Request;
use Formwork\Http\ResponseStatus;
use Formwork\Router\RouteParams;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ValueError;

#[CoversClass(FilesController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class FilesControllerTest extends TestCase
{
    use BuildsControllers;

    private string $filesPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesPath = $this->createDirectory(TESTS_TMP_PATH . '/site/files');
        FileSystem::write($this->filesPath . '/document.pdf', '%PDF-1.4 content');
        $this->createDirectory($this->filesPath . '/nested');
        FileSystem::write($this->filesPath . '/nested/inner.txt', 'inner');
        FileSystem::write(TESTS_TMP_PATH . '/site/config.yaml', 'secret: configuration');
        FileSystem::write(TESTS_TMP_PATH . '/site/secret.txt', 'outside of the files directory');
    }

    public function testFilesAreServed(): void
    {
        $response = $this->controller()->file(new RouteParams(['name' => 'document.pdf']));

        $this->assertInstanceOf(FileResponse::class, $response);
        $this->assertSame($this->filesPath . '/document.pdf', $this->fileOf($response));
        $response->prepare(new Request(server: ['REQUEST_METHOD' => 'GET']));
        $this->assertTrue($response->headers()->has('Etag'));
        $this->assertTrue($response->headers()->has('Last-Modified'));
    }

    public function testMetadataAreNotServed(): void
    {
        FileSystem::write($this->filesPath . '/document.pdf.meta.yaml', 'note: private');

        $this->assertSame(ResponseStatus::NotFound, $this->controller()->file(new RouteParams(['name' => 'document.pdf.meta.yaml']))->status());
    }

    public function testMissingFilesFallBackToTheErrorPage(): void
    {
        $response = $this->controller()->file(new RouteParams(['name' => 'missing.pdf']));

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertSame('error page', $response->content());
    }

    public function testDirectoriesAreNotServed(): void
    {
        $this->assertSame(ResponseStatus::NotFound, $this->controller()->file(new RouteParams(['name' => 'nested']))->status());
        $this->assertSame(ResponseStatus::NotFound, $this->controller()->file(new RouteParams(['name' => '.']))->status());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function traversalsProvider(): iterable
    {
        yield 'parent directory' => ['../secret.txt'];
        yield 'nested parents' => ['nested/../../secret.txt'];
        yield 'configuration' => ['../config.yaml'];
        yield 'backslashes' => ['..\secret.txt'];
        yield 'many parents' => ['../../../../../../../../../../etc/hostname'];
    }

    #[DataProvider('traversalsProvider')]
    public function testFilesOutsideTheFilesDirectoryAreNeverServed(string $name): void
    {
        $response = $this->controller()->file(new RouteParams(['name' => $name]));

        $this->assertNotInstanceOf(FileResponse::class, $response, 'Served ' . ($response instanceof FileResponse ? $this->fileOf($response) : ''));
        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    public function testFileNamesWithNullBytesAreNeverServed(): void
    {
        // PHP 8.6+ rejects paths with null bytes in filesystem checks, which earlier versions report as missing files
        if (PHP_VERSION_ID >= 80600) {
            $this->expectException(ValueError::class);
        }

        $response = $this->controller()->file(new RouteParams(['name' => "document.pdf\0../secret.txt"]));

        $this->assertSame(ResponseStatus::NotFound, $response->status());
    }

    private function controller(): FilesController
    {
        return $this->makeController(FilesController::class, ['files' => ['paths' => ['site' => $this->filesPath]]]);
    }
}
