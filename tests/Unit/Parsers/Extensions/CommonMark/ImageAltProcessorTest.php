<?php

namespace Formwork\Tests\Unit\Parsers\Extensions\CommonMark;

use DOMDocument;
use Formwork\Cms\Site;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Images\Image;
use Formwork\Pages\Page;
use Formwork\Parsers\Extensions\CommonMark\ImageAltProcessor;
use Formwork\Parsers\Markdown;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ImageAltProcessor::class)]
final class ImageAltProcessorTest extends TestCase
{
    public function testAltTextIsTakenFromTheFileMetadataWhenTheMarkdownOneIsEmpty(): void
    {
        $html = Markdown::parse('![](photo.jpg)', ['site' => $this->site('/', ['photo.jpg' => 'Metadata alt'])]);

        $this->assertStringContainsString('alt="Metadata alt"', $html);
    }

    public function testAltTextWrittenInMarkdownTakesPrecedenceOverTheMetadata(): void
    {
        $html = Markdown::parse('![written alt](photo.jpg)', ['site' => $this->site('/', ['photo.jpg' => 'Metadata alt'])]);

        $this->assertStringContainsString('alt="written alt"', $html);
        $this->assertStringNotContainsString('Metadata alt', $html);
    }

    public function testMarkdownAltIsPreservedWhenTheFileHasNoMetadata(): void
    {
        $html = Markdown::parse('![written alt](photo.jpg)', ['site' => $this->site('/', ['photo.jpg' => null])]);

        $this->assertStringContainsString('alt="written alt"', $html);
    }

    public function testMarkdownAltIsPreservedWhenTheFileIsUnknown(): void
    {
        $html = Markdown::parse('![written alt](other.jpg)', ['site' => $this->site('/', ['photo.jpg' => 'Metadata alt'])]);

        $this->assertStringContainsString('alt="written alt"', $html);
    }

    public function testMarkdownAltIsPreservedWhenThePageIsUnknown(): void
    {
        $html = Markdown::parse('![written alt](photo.jpg)', ['site' => $this->site('/', ['photo.jpg' => 'Metadata alt']), 'baseRoute' => '/elsewhere/']);

        $this->assertStringContainsString('alt="written alt"', $html);
    }

    public function testImagesWithoutUriAreLeftAsTheyAre(): void
    {
        $html = Markdown::parse('![written alt]()', ['site' => $this->site('/', ['' => 'Metadata alt'])]);

        $this->assertStringContainsString('alt="written alt"', $html);
    }

    public function testNoAltTextIsAddedWithoutASite(): void
    {
        $html = Markdown::parse('![](photo.jpg)');

        $this->assertStringContainsString('<img src="photo.jpg">', $html);
    }

    public function testPageIsLookedUpThroughTheBaseRoute(): void
    {
        $html = Markdown::parse('![](photo.jpg)', ['site' => $this->site('/blog/', ['photo.jpg' => 'From blog']), 'baseRoute' => '/blog/']);

        $this->assertStringContainsString('alt="From blog"', $html);
    }

    public function testMetadataIsEscapedInTheOutput(): void
    {
        $html = Markdown::parse('![](photo.jpg)', ['site' => $this->site('/', ['photo.jpg' => '"><script>alert(1)</script>'])]);

        $this->assertNotSame('', $html);

        $domDocument = new DOMDocument();
        @$domDocument->loadHTML($html);
        $this->assertSame(0, $domDocument->getElementsByTagName('script')->length);
        $this->assertSame('"><script>alert(1)</script>', $domDocument->getElementsByTagName('img')->item(0)?->getAttribute('alt'));
    }

    public function testExternalImagesDoNotConsultTheFiles(): void
    {
        $html = Markdown::parse('![remote](https://example.test/photo.jpg)', ['site' => $this->site('/', ['https://example.test/photo.jpg' => 'Should not be used'])]);

        $this->assertStringContainsString('alt="remote"', $html);
    }

    public function testOnlyImagesAreProcessed(): void
    {
        $html = Markdown::parse('[link](photo.jpg)', ['site' => $this->site('/', ['photo.jpg' => 'Metadata alt'])]);

        $this->assertStringNotContainsString('Metadata alt', $html);
    }

    public function testImageUriIsReplacedWithTheCachedOneWhenUsingCachedImages(): void
    {
        $html = Markdown::parse('![](photo.jpg)', ['site' => $this->siteWithImage('/cache/photo.jpg'), 'useCachedImages' => true]);

        $this->assertStringContainsString('src="/cache/photo.jpg"', $html);
        $this->assertStringContainsString('alt="Metadata alt"', $html);
    }

    public function testImageUriIsResolvedAsALinkWhenNotUsingCachedImages(): void
    {
        $html = Markdown::parse('![](photo.jpg)', ['site' => $this->siteWithImage('/cache/photo.jpg'), 'useCachedImages' => false]);

        $this->assertStringContainsString('src="/photo.jpg"', $html);
        $this->assertStringNotContainsString('/cache/', $html);
        $this->assertStringContainsString('alt="Metadata alt"', $html);
    }

    public function testImagesUsedMoreThanOnceAreProcessedOnce(): void
    {
        $cached = $this->createStub(Image::class);
        $cached->method('uri')->willReturn('/cache/photo.jpg');

        $image = $this->createMock(Image::class);
        $image->expects($this->once())->method('process')->willReturn($cached);

        $html = Markdown::parse("![](photo.jpg)\n\n![](photo.jpg)", ['site' => $this->siteWithFile($image), 'useCachedImages' => true]);

        $this->assertSame(2, substr_count($html, 'src="/cache/photo.jpg"'));
    }

    private function siteWithImage(string $cachedUri): Site
    {
        $cached = $this->createStub(Image::class);
        $cached->method('uri')->willReturn($cachedUri);

        $image = $this->createStub(Image::class);
        $image->method('process')->willReturn($cached);
        $image->method('get')->willReturn('Metadata alt');

        return $this->siteWithFile($image);
    }

    private function siteWithFile(File $file): Site
    {
        $files = $this->createStub(FileCollection::class);
        $files->method('get')->willReturn($file);

        $page = $this->createStub(Page::class);
        $page->method('files')->willReturn($files);

        $site = $this->createStub(Site::class);
        $site->method('findPage')->willReturn($page);
        $site->method('uri')->willReturnCallback(static fn(string $uri): string => $uri);
        return $site;
    }

    /**
     * @param array<string, string|null> $alts
     */
    private function site(string $route, array $alts): Site
    {
        $files = $this->createStub(FileCollection::class);
        $files->method('get')->willReturnCallback(function (string $name) use ($alts): ?File {
            if (!array_key_exists($name, $alts)) {
                return null;
            }
            $file = $this->createStub(File::class);
            $file->method('get')->willReturnCallback(static fn(string $key): ?string => $key === 'alt' ? $alts[$name] : null);
            return $file;
        });

        $page = $this->createStub(Page::class);
        $page->method('files')->willReturn($files);

        $site = $this->createStub(Site::class);
        $site->method('findPage')->willReturnCallback(static fn(string $requested): ?Page => $requested === $route ? $page : null);
        $site->method('uri')->willReturnCallback(static fn(string $uri): string => $uri);
        return $site;
    }
}
