<?php

namespace Formwork\Tests\Unit\Sanitizer\Parser;

use Dom\DocumentFragment;
use Dom\Element;
use Formwork\Sanitizer\Parser\HtmlParser;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(HtmlParser::class)]
final class HtmlParserTest extends TestCase
{
    public function testFragmentIsParsed(): void
    {
        $fragment = new HtmlParser()->parse('<p>Hello <b>world</b></p>');

        $this->assertInstanceOf(DocumentFragment::class, $fragment);
        $this->assertInstanceOf(Element::class, $fragment->firstChild);
        $this->assertSame('p', $fragment->firstChild->localName);
        $this->assertSame('Hello world', $fragment->textContent);
    }

    public function testUnclosedScriptContentIsPreservedAsText(): void
    {
        $htmlParser = new HtmlParser();

        $fragment = $htmlParser->parse('<script>alert(1)');

        $this->assertInstanceOf(DocumentFragment::class, $fragment);
        $this->assertInstanceOf(Element::class, $fragment->firstChild);
        $this->assertSame('script', $fragment->firstChild->localName);
        $this->assertSame('alert(1)', $fragment->firstChild->textContent);
    }

    public function testEmptyInputProducesAnEmptyFragment(): void
    {
        $fragment = new HtmlParser()->parse('');

        $this->assertInstanceOf(DocumentFragment::class, $fragment);
        $this->assertFalse($fragment->hasChildNodes());
    }

    public function testParsedHtmlIsSerializedBackUnchanged(): void
    {
        $htmlParser = new HtmlParser();
        $html = '<div class="a b" data-x="1"><img src="x.png" alt="x"><br>text &amp; more</div>';

        $this->assertSame($html, $htmlParser->serialize($htmlParser->parse($html)));
    }

    public function testAttributeValuesAreEscaped(): void
    {
        $htmlParser = new HtmlParser();
        $fragment = $htmlParser->parse('<a title="&quot;&lt;&amp;&gt;" href="/x?a=1&amp;b=2">link</a>');
        $this->assertInstanceOf(DocumentFragment::class, $fragment);

        $serialized = $htmlParser->serialize($fragment);

        $this->assertStringContainsString('title="&quot;<&amp;>"', $serialized);
        $this->assertStringContainsString('href="/x?a=1&amp;b=2"', $serialized);
    }

    public function testSerializingAnElementReturnsOnlyThatElement(): void
    {
        $htmlParser = new HtmlParser();
        $fragment = $htmlParser->parse('<p>one</p><p>two</p>');

        $this->assertInstanceOf(Element::class, $fragment->firstChild);
        $this->assertSame('<p>one</p>', $htmlParser->serialize($fragment->firstChild));
    }

    public function testNestingIsDeepEnoughToNotCrashTheParser(): void
    {
        $htmlParser = new HtmlParser();

        $fragment = $htmlParser->parse(str_repeat('<div>', 2000) . 'deep' . str_repeat('</div>', 2000));

        $this->assertInstanceOf(DocumentFragment::class, $fragment);
        $this->assertSame('deep', $fragment->textContent);
    }

    public function testInvalidUtf8BytesAreReplaced(): void
    {
        $fragment = new HtmlParser()->parse("<p>caf\xE9</p>");

        $this->assertSame("caf\u{FFFD}", $fragment->textContent);
    }

    public function testTemplateContentIsSerializedEvenIfNotAmongItsChildNodes(): void
    {
        $htmlParser = new HtmlParser();
        $fragment = $htmlParser->parse('<template><p>a</p></template>');

        $this->assertFalse($fragment->firstChild?->hasChildNodes());
        $this->assertSame('<template><p>a</p></template>', $htmlParser->serialize($fragment));
    }
}
