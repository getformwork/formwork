<?php

namespace Formwork\Tests\Unit\Files;

use Formwork\Config\Config;
use Formwork\Files\Exceptions\FileUriGenerationException;
use Formwork\Files\File;
use Formwork\Files\FileUriGenerator;
use Formwork\Http\Request;
use Formwork\Router\UriGenerator;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(FileUriGenerator::class)]
final class FileUriGeneratorTest extends TestCase
{
    public function testGeneratesTheSiteFileRoute(): void
    {
        $config = $this->config();
        $uri = $this->createMock(UriGenerator::class);
        $uri->expects($this->once())->method('route')->with('files', ['name' => 'logo.png'])->willReturn('/files/logo.png');

        $this->assertSame('/files/logo.png', $this->generator($config, $uri)->generate(new File('/site/files/logo.png')));
    }

    public function testGeneratesTheProcessedImageRoute(): void
    {
        $config = $this->config();
        $uri = $this->createMock(UriGenerator::class);
        $uri->expects($this->once())->method('route')->with('assets', ['type' => 'images', 'id' => 'abc123', 'name' => 'thumb.jpg'])->willReturn('/assets/images/abc123/thumb.jpg');

        $this->assertSame('/assets/images/abc123/thumb.jpg', $this->generator($config, $uri)->generate(new File('/assets/images/abc123/thumb.jpg')));
    }

    public function testGeneratesPageContentPathsWithoutNumericDirectoryPrefixes(): void
    {
        $config = $this->config();
        $uri = $this->createMock(UriGenerator::class);
        $uri->expects($this->once())->method('path')->with('/about/team/team.txt')->willReturn('/about/team/team.txt');

        $this->assertSame('/about/team/team.txt', $this->generator($config, $uri)->generate(new File('/site/content/pages/1-about/2-team/team.txt')));
    }

    public function testGeneratesPageContentPathsForNestedFilesInPageDirectories(): void
    {
        $uri = $this->createMock(UriGenerator::class);
        $uri->expects($this->once())->method('path')->with('/blog/2024/post/cover.jpg')->willReturn('/blog/2024/post/cover.jpg');

        $this->assertSame(
            '/blog/2024/post/cover.jpg',
            $this->generator($this->config(), $uri)->generate(new File('/site/content/pages/3-blog/1-2024/post/cover.jpg')),
        );
    }

    public function testGeneratesTheUrisOfAddedDirectories(): void
    {
        $fileUriGenerator = $this->generator($this->config(), $this->createStub(UriGenerator::class));
        $fileUriGenerator->add('/plugins/gallery/photos', static fn(File $file): string => '/gallery/' . $file->name());

        $this->assertSame('/gallery/photo.jpg', $fileUriGenerator->generate(new File('/plugins/gallery/photos/photo.jpg')));

        $this->expectException(FileUriGenerationException::class);
        $fileUriGenerator->generate(new File('/plugins/gallery/photos-private/photo.jpg'));
    }

    #[DataProvider('encodedFileNameProvider')]
    public function testFileNamesAreEncoded(string $path, string $expected): void
    {
        $uri = $this->createStub(UriGenerator::class);
        $uri->method('route')->willReturnCallback(static fn(string $name, array $params): string => "/{$name}/" . implode('/', $params));
        $uri->method('path')->willReturnArgument(0);

        $this->assertSame($expected, $this->generator($this->config(), $uri)->generate(new File($path)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function encodedFileNameProvider(): iterable
    {
        yield 'site files' => ['/site/files/My photo #1.png', '/files/My%20photo%20%231.png'];
        yield 'processed images' => ['/assets/images/abc/My photo #1.png', '/assets/images/abc/My%20photo%20%231.png'];
        yield 'pages' => ['/site/content/pages/1-about/My photo #1.png', '/about/My%20photo%20%231.png'];
    }

    public function testUnknownPathRaisesTheDomainException(): void
    {
        $generator = $this->generator($this->config(), $this->createStub(UriGenerator::class));

        $this->expectException(FileUriGenerationException::class);
        $this->expectExceptionMessageIsOrContains('missing file generator');
        $generator->generate(new File('/outside/file.txt'));
    }

    public function testAbsoluteUriResolvesTheGeneratedUriAgainstTheRequestUri(): void
    {
        $request = new Request(server: [
            'REQUEST_URI' => '/panel/current',
            'HTTP_HOST'   => 'example.test',
            'SERVER_NAME' => 'example.test',
            'SERVER_PORT' => '443',
            'HTTPS'       => 'on',
        ]);
        $uri = $this->createStub(UriGenerator::class);
        $fileUriGenerator = new FileUriGenerator($this->config(), $request, $uri);
        $file = new File('/site/files/logo.png');
        $uri->method('route')->willReturn('/files/logo.png');

        $this->assertSame('https://example.test/files/logo.png', $fileUriGenerator->generateAbsolute($file));
    }

    #[DataProvider('siblingDirectoryProvider')]
    public function testDirectoriesSharingOnlyAPrefixWithAConfiguredPathAreNotMatched(string $path): void
    {
        $generator = $this->generator($this->config(), $this->createStub(UriGenerator::class));

        $this->expectException(FileUriGenerationException::class);
        $generator->generate(new File($path));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function siblingDirectoryProvider(): iterable
    {
        yield 'site files' => ['/site/files-private/secret.png'];
        yield 'processed images' => ['/assets/images-cache/abc/thumb.jpg'];
        yield 'pages' => ['/site/content/pages-draft/about/team.txt'];
    }

    private function config(): Config
    {
        return new Config(['system' => [
            'files'  => ['paths' => ['site' => '/site/files']],
            'images' => ['processPath' => '/assets/images'],
            'pages'  => ['path' => '/site/content/pages'],
        ]], resolved: true);
    }

    private function generator(Config $config, UriGenerator $uri): FileUriGenerator
    {
        return new FileUriGenerator($config, new Request(), $uri);
    }
}
