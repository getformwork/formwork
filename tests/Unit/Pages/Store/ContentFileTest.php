<?php

namespace Formwork\Tests\Unit\Pages\Store;

use Formwork\Pages\Store\ContentFile;
use Formwork\Parsers\Exceptions\ParseException;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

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

    /**
     * @param array<string, mixed> $frontmatter
     */
    #[DataProvider('provideFrontmatters')]
    public function testFormattedContentsCanBeReadAgain(array $frontmatter): void
    {
        $path = TESTS_TMP_PATH . '/page.md';
        FileSystem::write($path, ContentFile::format($frontmatter, 'Content'));
        $contentFile = new ContentFile($path);

        $this->assertSame($frontmatter, $contentFile->frontmatter());
        $this->assertSame('Content', $contentFile->content());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideFrontmatters(): iterable
    {
        yield 'empty' => [[]];
        yield 'values' => [['title' => 'Page', 'tags' => ['a', 'b']]];
        yield 'delimiter in a value' => [['title' => '---']];
        yield 'multiline value at the end' => [['title' => 'Page', 'text' => "First\nSecond"]];
        yield 'multiline value ending with a newline' => [['title' => 'Page', 'text' => "First\nSecond\n"]];
        yield 'multiline value ending with empty lines' => [['title' => 'Page', 'text' => "First\nSecond\n\n\n"]];
        yield 'multiline value with a delimiter at the end' => [['title' => 'Page', 'text' => "First\n---\nSecond"]];
    }

    public function testInvalidFrontmatterReportsTheFileAndTheLineOfTheContentFile(): void
    {
        $path = TESTS_TMP_PATH . '/page.md';
        FileSystem::write($path, "\n---\ntitle: Page\ntags: [unclosed\n---\nContent\n");

        try {
            new ContentFile($path);
            $this->fail('Expected a parse exception');
        } catch (ParseException $e) {
            $this->assertStringContainsString($path, $e->getMessage());
            $this->assertSame(4, $e->parsedLine());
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
            ['title' => 'One --- two', 'text' => "---\n"],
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
            ['title' => 'One---', 'text' => "-----\n"],
            'Two',
        ];
        yield 'multiline value with windows line endings' => ["---\r\ntext: |\r\n    One\r\n    two\r\n---\r\nThree", ['text' => "One\ntwo\n"], 'Three'];
        yield 'tabs after the last value' => ["---\ntitle: A\n\t\n---\nOne", ['title' => 'A'], 'One'];
        yield 'no frontmatter' => ["# One\r\n\r\nTwo\r\n", [], "# One\n\nTwo"];
        yield 'empty' => ['', [], ''];
        yield 'horizontal rule without frontmatter' => ["One\n\n---\n\nTwo\n", [], "One\n\n---\n\nTwo"];
        yield 'horizontal rules without frontmatter' => ["One\n\n---\n\nTwo\n\nThree\n\n---\n\nFour", [], "One\n\n---\n\nTwo\n\nThree\n\n---\n\nFour"];
        yield 'delimiter inside a word' => ["a---\ntitle: A\nb---", [], "a---\ntitle: A\nb---"];
        yield 'large content' => [
            "---\ntitle: A\n---\n" . str_repeat("Lorem ipsum\n", 200000) . 'End',
            ['title' => 'A'],
            str_repeat("Lorem ipsum\n", 200000) . 'End',
        ];
    }

    #[DataProvider('provideUnclosedFrontmatters')]
    public function testUnclosedFrontmattersAreRejected(string $contents, int $line): void
    {
        $path = TESTS_TMP_PATH . '/page.md';
        FileSystem::write($path, $contents);

        $this->expectException(ParseException::class);
        $this->expectExceptionMessageIs("The frontmatter is not closed in \"{$path}\" at line {$line}");
        new ContentFile($path);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideUnclosedFrontmatters(): iterable
    {
        yield 'only one delimiter' => ["\n\n---\ntitle: A\n", 3];
        yield 'only a delimiter' => ['---', 1];
        yield 'single line' => ['--- title: A ---', 1];
    }
}
