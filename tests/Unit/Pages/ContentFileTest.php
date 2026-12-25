<?php

namespace Formwork\Tests\Unit\Pages;

use Formwork\Pages\ContentFile;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Exception\ParseException;
use UnexpectedValueException;

#[CoversClass(ContentFile::class)]
#[UsesTempDirectory]
final class ContentFileTest extends TestCase
{
    public function testParsesFrontmatterAndNormalizesContentLineEndings(): void
    {
        $path = TESTS_PATH . '/Unit/Pages/Fixtures/site/about/page.md';
        $contentFile = new ContentFile($path);

        $this->assertSame(['title' => 'About'], $contentFile->frontmatter());
        $this->assertSame('This page introduces the project and explains where to find the main sections of the site.', $contentFile->content());
        $this->assertFalse($contentFile->isEmpty());
    }

    public function testEmptyContentFileIsReportedAsEmpty(): void
    {
        $contentFile = new ContentFile(TESTS_PATH . '/Unit/Pages/Fixtures/site/empty/page.md');

        $this->assertSame([], $contentFile->frontmatter());
        $this->assertSame('', $contentFile->content());
        $this->assertTrue($contentFile->isEmpty());
    }

    public function testInvalidPageFormatIsRejected(): void
    {
        $path = TESTS_TMP_PATH . '/invalid-page.md';
        FileSystem::write($path, 'not a page');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains("Invalid page format in \"{$path}\"");
        new ContentFile($path);
    }

    public function testInvalidFrontmatterReportsTheFileAndTheLineOfTheContentFile(): void
    {
        $path = TESTS_TMP_PATH . '/page.md';
        FileSystem::write($path, "\n---\ntitle: Page\ntags: [unclosed\n---\nContent\n");

        try {
            new ContentFile($path);
            $this->fail('Expected a parse exception');
        } catch (ParseException $e) {
            $this->assertSame($path, $e->getParsedFile());
            $this->assertSame(4, $e->getParsedLine());
        }
    }

    /**
     * @param array<string, mixed> $frontmatter
     */
    #[DataProvider('provideContents')]
    public function testFrontmatterIsSeparatedFromTheContent(string $contents, array $frontmatter, string $content): void
    {
        $path = TESTS_TMP_PATH . '/page.md';
        FileSystem::write($path, $contents);
        $contentFile = new ContentFile($path);

        $this->assertSame($frontmatter, $contentFile->frontmatter());
        $this->assertSame($content, $contentFile->content());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function provideContents(): iterable
    {
        yield 'horizontal rule' => ["---\ntitle: A\n---\nOne\n\n---\n\nTwo\n", ['title' => 'A'], "One\n\n---\n\nTwo"];
        yield 'windows line endings' => ["---\r\ntitle: A\r\n---\r\nOne\r\nTwo\r\n", ['title' => 'A'], "One\nTwo"];
        yield 'text before' => ["x---\n ---\n---\ntitle: A\n---\n", ['title' => 'A'], ''];
        yield 'empty frontmatter' => ["---\n---\nOne\n\n---\n\nTwo", [], "One\n\n---\n\nTwo"];
        yield 'delimiters inside lines' => [
            "---\ntitle: One --- two\ntext: |\n    ---\n---\nOne",
            ['title' => 'One --- two', 'text' => '---'],
            'One',
        ];
        yield 'delimiter attached to a multiline value' => [
            "---\ntitle: A\ntext: |-\n    One\n    two---\nThree\n\n---\n\nFour",
            ['title' => 'A', 'text' => "One\ntwo"],
            "Three\n\n---\n\nFour",
        ];
        yield 'delimiter attached without content' => ["---\ntext: |-\n    One\n    two---", ['text' => "One\ntwo"], ''];
        yield 'dashes at the end of a value' => [
            "---\ntitle: One---\ntext: |\n    -----\n---\nTwo",
            ['title' => 'One---', 'text' => '-----'],
            'Two',
        ];
        yield 'large content' => [
            "---\ntitle: A\n---\n" . str_repeat("Lorem ipsum\n", 200000) . 'End',
            ['title' => 'A'],
            str_repeat("Lorem ipsum\n", 200000) . 'End',
        ];
    }

    #[DataProvider('provideInvalidContents')]
    public function testContentsWithoutFrontmatterAreRejected(string $contents): void
    {
        $path = TESTS_TMP_PATH . '/page.md';
        FileSystem::write($path, $contents);

        $this->expectException(UnexpectedValueException::class);
        new ContentFile($path);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidContents(): iterable
    {
        yield 'empty' => [''];
        yield 'only one delimiter' => ["---\ntitle: A\n"];
        yield 'only a delimiter' => ['---'];
        yield 'single line' => ['--- title: A ---'];
        yield 'delimiter inside a word' => ["a---\ntitle: A\nb---"];
    }
}
