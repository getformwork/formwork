<?php

namespace Formwork\Tests\Unit\Parsers\Extensions\CommonMark;

use DOMDocument;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Images\Image;
use Formwork\Parsers\Extensions\CommonMark\ImageAltProcessor;
use Formwork\Parsers\Markdown;
use Formwork\Site;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ImageAltProcessor::class)]
final class ImageAltProcessorTest extends TestCase
{
    public function testAltTextIsTakenFromTheFileMetadataWhenTheMarkdownOneIsEmpty(): void
    {
        $html = Markdown::parse('![](photo.jpg)', ['files' => $this->files(['photo.jpg' => 'Metadata alt'])]);

        $this->assertStringContainsString('alt="Metadata alt"', $html);
    }

    public function testAltTextWrittenInMarkdownTakesPrecedenceOverTheMetadata(): void
    {
        $html = Markdown::parse('![written alt](photo.jpg)', ['files' => $this->files(['photo.jpg' => 'Metadata alt'])]);

        $this->assertStringContainsString('alt="written alt"', $html);
        $this->assertStringNotContainsString('Metadata alt', $html);
    }

    public function testMarkdownAltIsPreservedWhenTheFileHasNoMetadata(): void
    {
        $html = Markdown::parse('![written alt](photo.jpg)', ['files' => $this->files(['photo.jpg' => null])]);

        $this->assertStringContainsString('alt="written alt"', $html);
    }

    public function testMarkdownAltIsPreservedWhenTheFileIsUnknown(): void
    {
        $html = Markdown::parse('![written alt](other.jpg)', ['files' => $this->files(['photo.jpg' => 'Metadata alt'])]);

        $this->assertStringContainsString('alt="written alt"', $html);
    }

    public function testImagesWithoutUriAreLeftAsTheyAre(): void
    {
        $html = Markdown::parse('![written alt]()', ['files' => $this->files(['' => 'Metadata alt'])]);

        $this->assertStringContainsString('alt="written alt"', $html);
    }

    public function testNoAltTextIsAddedWithoutFiles(): void
    {
        $html = Markdown::parse('![](photo.jpg)');

        $this->assertStringContainsString('<img src="photo.jpg">', $html);
    }

    public function testMetadataIsEscapedInTheOutput(): void
    {
        $html = Markdown::parse('![](photo.jpg)', ['files' => $this->files(['photo.jpg' => '"><script>alert(1)</script>'])]);

        $this->assertNotSame('', $html);

        $domDocument = new DOMDocument();
        @$domDocument->loadHTML($html);
        $this->assertSame(0, $domDocument->getElementsByTagName('script')->length);
        $this->assertSame('"><script>alert(1)</script>', $domDocument->getElementsByTagName('img')->item(0)?->getAttribute('alt'));
    }

    public function testExternalImagesDoNotConsultTheFiles(): void
    {
        $html = Markdown::parse('![remote](https://example.test/photo.jpg)', ['files' => $this->files(['https://example.test/photo.jpg' => 'Should not be used'])]);

        $this->assertStringContainsString('alt="remote"', $html);
    }

    public function testOnlyImagesAreProcessed(): void
    {
        $html = Markdown::parse('[link](photo.jpg)', ['files' => $this->files(['photo.jpg' => 'Metadata alt'])]);

        $this->assertStringNotContainsString('Metadata alt', $html);
    }

    public function testImageUriIsReplacedWithTheCachedOneWhenUsingCachedImages(): void
    {
        $html = Markdown::parse('![](photo.jpg)', ['files' => $this->filesWithImage('/cache/photo.jpg'), 'useCachedImages' => true]);

        $this->assertStringContainsString('src="/cache/photo.jpg"', $html);
        $this->assertStringContainsString('alt="Metadata alt"', $html);
    }

    public function testImageUriIsResolvedAsALinkWhenNotUsingCachedImages(): void
    {
        $site = $this->createStub(Site::class);
        $site->method('uri')->willReturnCallback(static fn(string $uri): string => $uri);

        $html = Markdown::parse('![](photo.jpg)', ['site' => $site, 'files' => $this->filesWithImage('/cache/photo.jpg'), 'useCachedImages' => false]);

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

        $html = Markdown::parse("![](photo.jpg)\n\n![](photo.jpg)", ['files' => $this->filesWithFile($image), 'useCachedImages' => true]);

        $this->assertSame(2, substr_count($html, 'src="/cache/photo.jpg"'));
    }

    private function filesWithImage(string $cachedUri): FileCollection
    {
        $cached = $this->createStub(Image::class);
        $cached->method('uri')->willReturn($cachedUri);

        $image = $this->createStub(Image::class);
        $image->method('process')->willReturn($cached);
        $image->method('get')->willReturn('Metadata alt');

        return $this->filesWithFile($image);
    }

    private function filesWithFile(File $file): FileCollection
    {
        $files = $this->createStub(FileCollection::class);
        $files->method('get')->willReturn($file);

        return $files;
    }

    /**
     * @param array<string, string|null> $alts
     */
    private function files(array $alts): FileCollection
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

        return $files;
    }
}
