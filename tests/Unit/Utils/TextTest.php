<?php

namespace Formwork\Tests\Unit\Utils;

use Formwork\Tests\Environment;
use Formwork\Tests\TestCase;
use Formwork\Utils\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

#[CoversClass(Text::class)]
final class TextTest extends TestCase
{
    protected function tearDown(): void
    {
        Environment::enableExtension('mbstring');
        parent::tearDown();
    }

    public function testWhitespaceIsCollapsedAndTrimmed(): void
    {
        $this->assertSame('Hello World!', Text::normalizeWhitespace("  Hello   World!  \n"));
        $this->assertSame('Hello World!', Text::normalizeWhitespace("Hello\tWorld!"));
        $this->assertSame('', Text::normalizeWhitespace("   \n\t  "));
    }

    public function testSplitWordsIgnoresExtraWhitespace(): void
    {
        $this->assertSame(['Hello', 'World!'], Text::splitWords('Hello World!'));
        $this->assertSame(['Hello', 'World!'], Text::splitWords("  Hello   World!  \n"));
        $this->assertSame(['Hello', 'World!'], Text::splitWords("Hello\tWorld!"));
        $this->assertSame([], Text::splitWords("   \n\t  "));
    }

    public function testSplitWordsPreservesTheRestInTheLastItem(): void
    {
        $this->assertSame(['Hello', 'World! This is a test.'], Text::splitWords('Hello World! This is a test.', 2));
        $this->assertSame(['Hello', 'World!', 'This is a test.'], Text::splitWords('Hello World! This is a test.', 3));
    }

    public function testCountWordsIgnoresExtraWhitespace(): void
    {
        $this->assertSame(6, Text::countWords('Hello World! This is a test.'));
        $this->assertSame(6, Text::countWords("  Hello   World!  \nThis is a test.  "));
        $this->assertSame(6, Text::countWords("Hello\tWorld! This is a test."));
        $this->assertSame(0, Text::countWords("   \n\t  "));
    }

    public function testTruncateCutsAtAWordBoundary(): void
    {
        $this->assertSame('Hello…', Text::truncate('Hello World!', 5));
        $this->assertSame('Hello…', Text::truncate('Hello World!', 8));
        $this->assertSame('Hello World!', Text::truncate('Hello World!', 20));
    }

    public function testTruncateRequiresMbstring(): void
    {
        Environment::disableExtension('mbstring');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('requires the extension "mbstring" to be enabled');
        Text::truncate('Hello World!', 5);
    }

    public function testTruncateWordsPreservesTheGivenNumberOfWords(): void
    {
        $this->assertSame('Hello…', Text::truncateWords('Hello World! This is a test.', 1));
        $this->assertSame('Hello World! This…', Text::truncateWords('Hello World! This is a test.', 3));
        $this->assertSame('Hello World! This is a test.', Text::truncateWords('Hello World! This is a test.', 10));
    }

    public function testTruncatePreservesTextThatFitsExactly(): void
    {
        $this->assertSame('Hello world', Text::truncate('Hello world', 11));
        $this->assertSame('Hello…', Text::truncate('Hello world', 10));
    }

    public function testTruncateCutsAtTheLastWordThatFits(): void
    {
        $this->assertSame('Hello…', Text::truncate('Hello wonderful world', 12));
        $this->assertSame('Hello wonderful…', Text::truncate('Hello wonderful world', 15));
        $this->assertSame('Hello wonderful…', Text::truncate('Hello wonderful world', 16));
    }

    public function testTruncateNormalizesWhitespaceBeforeMeasuring(): void
    {
        $this->assertSame('Hello world', Text::truncate("  Hello \n\t world  ", 20));
    }

    public function testTruncateCountsMultibyteCharacters(): void
    {
        $this->assertSame('Così è la…', Text::truncate('Così è la vita ancora', 10));
    }

    public function testTruncateUsesTheGivenEllipsis(): void
    {
        $this->assertSame('Hello...', Text::truncate('Hello world', 7, '...'));
    }

    public function testTruncateWordsPreservesTextWithExactlyTheGivenWords(): void
    {
        $this->assertSame('one two three', Text::truncateWords('one two three', 3));
        $this->assertSame('one two…', Text::truncateWords('one two three', 2));
        $this->assertSame('…', Text::truncateWords('one two three', 0));
    }

    public function testTruncateWordsIgnoresExtraWhitespace(): void
    {
        $this->assertSame('one…', Text::truncateWords("  one   two\n", 1));
        $this->assertSame('', Text::truncateWords('', 2));
    }

    public function testReadingTimeIsAtLeastOneMinute(): void
    {
        $this->assertSame(1, Text::readingTime(''));
        $this->assertSame(1, Text::readingTime('This is a short text.'));
        $this->assertSame(3, Text::readingTime(str_repeat('This is a short text. ', 100)));
    }
}
