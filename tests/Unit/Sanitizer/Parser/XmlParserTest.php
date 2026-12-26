<?php

namespace Formwork\Tests\Unit\Sanitizer\Parser;

use Dom\DocumentFragment;
use Dom\Element;
use Formwork\Sanitizer\Parser\HtmlParser;
use Formwork\Sanitizer\Parser\XmlParser;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(XmlParser::class)]
final class XmlParserTest extends TestCase
{
    public function testWellFormedMarkupIsParsedIntoAFragment(): void
    {
        $fragment = new XmlParser()->parse('<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>');

        $this->assertInstanceOf(DocumentFragment::class, $fragment);
        $this->assertInstanceOf(Element::class, $fragment->firstChild);
        $this->assertSame('svg', $fragment->firstChild->nodeName);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedMarkupProvider(): iterable
    {
        yield 'unclosed element' => ['<svg><path>'];
        yield 'mismatched tags' => ['<a><b></a></b>'];
        yield 'unquoted attribute' => ['<svg width=10></svg>'];
        yield 'duplicate attribute' => ['<svg a="1" a="2"></svg>'];
        yield 'undefined entity' => ['<p>&nbsp;</p>'];
        yield 'unescaped ampersand' => ['<p>a & b</p>'];
        yield 'invalid control character' => ["<p>\x01</p>"];
        yield 'end tag without a start tag' => ['</fragment><p/><fragment>'];
        yield 'xml declaration in the middle' => ['<p/><?xml version="1.0"?>'];
    }

    #[DataProvider('malformedMarkupProvider')]
    public function testMalformedMarkupYieldsNull(string $markup): void
    {
        $this->assertNull(new XmlParser()->parse($markup));
    }

    public function testMalformedMarkupDoesNotEmitWarnings(): void
    {
        $this->assertNull(new XmlParser()->parse('<svg><unclosed></svg>'));
    }

    public function testEmptyInputProducesAnEmptyFragment(): void
    {
        $this->assertFalse(new XmlParser()->parse('')?->hasChildNodes());
    }

    public function testTextOnlyInputIsAccepted(): void
    {
        $fragment = new XmlParser()->parse('just text');

        $this->assertInstanceOf(DocumentFragment::class, $fragment);
        $this->assertSame('just text', $fragment->textContent);
    }

    public function testExternalEntitiesAreNeverResolved(): void
    {
        $secret = tempnam(sys_get_temp_dir(), 'formwork-xxe');
        $this->assertNotFalse($secret);
        file_put_contents($secret, 'TOP-SECRET');

        try {
            $xmlParser = new XmlParser();
            $fragment = $xmlParser->parse('<!DOCTYPE r [<!ENTITY x SYSTEM "file://' . $secret . '">]><r>&x;</r>');
            $output = $fragment === null ? '' : $xmlParser->serialize($fragment);
        } finally {
            unlink($secret);
        }

        $this->assertStringNotContainsString('TOP-SECRET', $output);
    }

    public function testEntityExpansionBombsAreNotExpanded(): void
    {
        $bomb = '<!DOCTYPE b [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;"><!ENTITY c "&b;&b;&b;&b;&b;&b;&b;&b;&b;&b;">]><r>&c;</r>';
        $xmlParser = new XmlParser();

        $fragment = $xmlParser->parse($bomb);
        $output = $fragment === null ? '' : $xmlParser->serialize($fragment);

        $this->assertLessThan(500, strlen($output));
    }

    public function testSerializingAFragmentReturnsItsMarkup(): void
    {
        $xmlParser = new XmlParser();
        $fragment = $xmlParser->parse('<p class="a">text</p><p>more</p>');
        $this->assertInstanceOf(DocumentFragment::class, $fragment);

        $this->assertSame('<p class="a">text</p><p>more</p>', $xmlParser->serialize($fragment));
    }

    public function testSerializingAnElementReturnsOnlyThatElement(): void
    {
        $xmlParser = new XmlParser();
        $fragment = $xmlParser->parse('<p>one</p><p>two</p>');

        $this->assertInstanceOf(Element::class, $fragment?->lastChild);
        $this->assertSame('<p>two</p>', $xmlParser->serialize($fragment->lastChild));
    }

    public function testNodesOfHtmlDocumentsCannotBeSerialized(): void
    {
        $fragment = new HtmlParser()->parse('<p>a</p>');

        $this->expectException(UnexpectedValueException::class);
        new XmlParser()->serialize($fragment);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function markupWithPrologProvider(): iterable
    {
        yield 'xml declaration' => ['<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg"/>'];
        yield 'xml declaration and newline' => ["<?xml version=\"1.0\"?>\n<svg xmlns=\"http://www.w3.org/2000/svg\"/>"];
        yield 'byte order mark' => ["\xEF\xBB\xBF<?xml version=\"1.0\"?><svg xmlns=\"http://www.w3.org/2000/svg\"/>"];
        yield 'public doctype' => ['<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>'];
        yield 'comments and processing instructions' => ['<?xml version="1.0"?><!-- Generator: Editor --><?xml-stylesheet href="style.css"?><svg xmlns="http://www.w3.org/2000/svg"/>'];
    }

    #[DataProvider('markupWithPrologProvider')]
    public function testTheDocumentPrologIsRemoved(string $markup): void
    {
        $xmlParser = new XmlParser();
        $fragment = $xmlParser->parse($markup);

        $this->assertInstanceOf(DocumentFragment::class, $fragment);
        $this->assertSame('<svg xmlns="http://www.w3.org/2000/svg"/>', $xmlParser->serialize($fragment));
    }

    public function testEntitiesDefinedInTheRemovedDoctypeMakeTheMarkupInvalid(): void
    {
        $this->assertNull(new XmlParser()->parse('<!DOCTYPE svg [<!ENTITY x "y">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>'));
    }

    public function testSpecialCharactersAreEscapedWhenSerializing(): void
    {
        $xmlParser = new XmlParser();
        $fragment = $xmlParser->parse('<p title="&quot;&lt;">&lt;&amp;&gt;</p>');
        $this->assertInstanceOf(DocumentFragment::class, $fragment);

        $this->assertSame('<p title="&quot;&lt;">&lt;&amp;&gt;</p>', $xmlParser->serialize($fragment));
    }
}
