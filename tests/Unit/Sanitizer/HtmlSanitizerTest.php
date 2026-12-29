<?php

namespace Formwork\Tests\Unit\Sanitizer;

use Closure;
use Formwork\Sanitizer\HtmlSanitizer;
use Formwork\Sanitizer\Reference\HtmlReference;
use Formwork\Sanitizer\SanitizeElementsMethod;
use Formwork\Tests\TestCase;
use Generator;
use InvalidArgumentException;
use Iterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(HtmlSanitizer::class)]
final class HtmlSanitizerTest extends TestCase
{
    #[DataProvider('safeMarkupProvider')]
    public function testSafeMarkupIsPreserved(string $markup): void
    {
        $this->assertSame($markup, new HtmlSanitizer()->sanitize($markup));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeMarkupProvider(): iterable
    {
        yield 'text' => ['Plain text'];
        yield 'formatting' => ['<p>Hello <b>world</b> and <em>everyone</em></p>'];
        yield 'link' => ['<a href="https://example.test/a?b=1" target="_blank" rel="noopener">link</a>'];
        yield 'relative link' => ['<a href="/relative/path#section">link</a>'];
        yield 'mail link' => ['<a href="mailto:user@example.test">mail</a>'];
        yield 'image' => ['<img src="/image.png" alt="Alt">'];
        yield 'image with srcset' => ['<img src="a.png" srcset="a.png 1x, b.png 2x">'];
        yield 'list' => ['<ul><li>One</li><li>Two</li></ul>'];
        yield 'table' => ['<table><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>'];
        yield 'escaped text' => ['<p>1 &lt; 2 &amp;&amp; 3 &gt; 2</p>'];
        yield 'form control' => ['<form><button formaction="https://example.test/submit">Go</button></form>'];
        yield 'meta refresh without URL' => ['<meta http-equiv="refresh" content="5">'];
        yield 'meta refresh with whitespace separator to a safe URL' => ['<meta http-equiv="refresh" content="5 url=https://example.test">'];
        yield 'meta refresh with fractional delay to a safe URL' => ['<meta http-equiv="refresh" content="0.5;url=/relative">'];
        yield 'meta refresh to a safe URL' => ['<meta http-equiv="refresh" content="5;url=https://example.test">'];
    }

    #[DataProvider('dangerousElementProvider')]
    public function testDangerousElementsAreRemoved(string $markup, string $expected): void
    {
        $this->assertSame($expected, new HtmlSanitizer()->sanitize($markup));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dangerousElementProvider(): iterable
    {
        yield 'script' => ['<p>a</p><script>alert(1)</script>', '<p>a</p>'];
        yield 'style' => ['<style>p { display: none }</style><p>a</p>', '<p>a</p>'];
        yield 'iframe' => ['<iframe src="https://example.test"></iframe><p>a</p>', '<p>a</p>'];
        yield 'object' => ['<object data="x"></object><p>a</p>', '<p>a</p>'];
        yield 'embed' => ['<embed src="x"><p>a</p>', '<p>a</p>'];
        yield 'base' => ['<base href="https://evil.test/"><p>a</p>', '<p>a</p>'];
        yield 'template' => ['<template><img src=x onerror=alert(1)></template><p>a</p>', '<p>a</p>'];
        yield 'nested template' => ['<div><template><template><script>alert(1)</script></template></template>a</div>', '<div>a</div>'];
        yield 'unknown element' => ['<div><custom-element>a</custom-element></div>', '<div></div>'];
        yield 'mathml' => ['<math><mtext><style><img src=x onerror=alert(1)></style></mtext></math>', ''];
        yield 'noscript breakout' => ['<noscript><p title="</noscript><img src=x onerror=alert(1)>">', ''];
    }

    #[DataProvider('eventHandlerProvider')]
    public function testEventHandlersAreRemoved(string $attribute): void
    {
        $html = new HtmlSanitizer()->sanitize('<p ' . $attribute . '="alert(1)" title="kept">text</p>');

        $this->assertSame('<p title="kept">text</p>', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function eventHandlerProvider(): iterable
    {
        yield 'onclick' => ['onclick'];
        yield 'onerror' => ['onerror'];
        yield 'onload' => ['onload'];
        yield 'onmouseover' => ['onmouseover'];
        yield 'onfocus' => ['onfocus'];
        yield 'uppercase' => ['ONCLICK'];
    }

    #[DataProvider('uriAttributeProvider')]
    public function testEveryUriAttributeIsValidated(string $attribute): void
    {
        $html = new HtmlSanitizer()->sanitize('<a ' . $attribute . '="javascript:alert(1)">text</a>');

        $this->assertSame('<a>text</a>', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function uriAttributeProvider(): iterable
    {
        foreach (HtmlReference::URI_ATTRIBUTES as $attribute) {
            yield $attribute => [$attribute];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlAttributeProvider(): iterable
    {
        $attributes = [
            'action', 'archive', 'background', 'cite', 'classid', 'codebase', 'data', 'dynsrc', 'formaction',
            'href', 'icon', 'imagesrcset', 'itemid', 'itemtype', 'longdesc', 'lowsrc', 'manifest', 'ping',
            'poster', 'profile', 'src', 'srcset', 'usemap',
        ];

        foreach ($attributes as $attribute) {
            yield $attribute => [$attribute];
        }
    }

    #[DataProvider('formactionProvider')]
    public function testFormactionIsValidatedOnEveryControl(string $markup, string $expected): void
    {
        $this->assertSame($expected, new HtmlSanitizer()->sanitize($markup));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function formactionProvider(): iterable
    {
        yield 'button' => ['<form><button formaction="javascript:alert(document.domain)">Click</button></form>', '<form><button>Click</button></form>'];
        yield 'input submit' => ['<input type="submit" formaction="javascript:alert(1)">', '<input type="submit">'];
        yield 'input image' => ['<input type="image" formaction="javascript:alert(1)">', '<input type="image">'];
        yield 'mixed case' => ['<button formaction="JaVaScRiPt:alert(1)">x</button>', '<button>x</button>'];
        yield 'leading whitespace' => ['<button formaction=" javascript:alert(1)">x</button>', '<button>x</button>'];
        yield 'encoded scheme' => ['<button formaction="&#x6A;avascript:alert(1)">x</button>', '<button>x</button>'];
        yield 'data URI' => ['<button formaction="data:text/html,<script>alert(1)</script>">x</button>', '<button>x</button>'];
        yield 'safe URL' => ['<button formaction="https://example.test/ok">x</button>', '<button formaction="https://example.test/ok">x</button>'];
        yield 'relative URL' => ['<button formaction="/submit">x</button>', '<button formaction="/submit">x</button>'];
    }

    #[DataProvider('srcsetProvider')]
    public function testSrcsetCandidatesAreAllValidated(string $attribute, string $value, bool $kept): void
    {
        $html = new HtmlSanitizer()->sanitize('<img ' . $attribute . '="' . $value . '">');

        if ($kept) {
            $this->assertStringContainsString($attribute . '="' . $value . '"', $html);
        } else {
            $this->assertSame('<img>', $html);
        }
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function srcsetProvider(): iterable
    {
        yield 'single safe candidate' => ['srcset', 'a.png', true];
        yield 'safe candidates with descriptors' => ['srcset', 'a.png 1x, b.png 2x', true];
        yield 'safe candidates with widths' => ['srcset', 'small.png 320w, large.png 960w', true];
        yield 'imagesrcset' => ['imagesrcset', 'a.png 1x, b.png 2x', true];
        yield 'single unsafe candidate' => ['srcset', 'javascript:alert(1)', false];
        yield 'unsafe candidate with descriptor' => ['srcset', 'javascript:alert(1) 1x', false];
        yield 'unsafe first candidate' => ['srcset', 'javascript:alert(1) 1x, ok.png 2x', false];
        yield 'unsafe last candidate' => ['srcset', 'ok.png 1x, javascript:alert(1) 2x', false];
        yield 'unsafe candidate without space after the comma' => ['srcset', 'ok.png 1x,javascript:alert(1) 2x', false];
        yield 'unsafe candidate with surrounding spaces' => ['srcset', '  ok.png  ,  javascript:alert(1)  ', false];
        yield 'encoded unsafe candidate' => ['srcset', 'java&#115;cript:alert(1) 1x', false];
        yield 'unsafe imagesrcset' => ['imagesrcset', 'ok.png 1x, javascript:alert(1) 2x', false];
        yield 'data URI candidate' => ['srcset', 'data:text/html;base64,PHNjcmlwdD4= 1x', false];
        yield 'unsafe candidate with an unexpected descriptor' => ['srcset', 'javascript:alert(1) foo', false];
        yield 'unsafe candidate with several descriptors' => ['srcset', 'javascript:alert(1) 2x 3x', false];
    }

    #[DataProvider('metaRefreshProvider')]
    public function testMetaRefreshWithUnsafeUrisIsRemoved(string $markup, string $expected): void
    {
        $this->assertSame($expected, new HtmlSanitizer()->sanitize($markup));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function metaRefreshProvider(): iterable
    {
        yield 'url prefix' => ['<meta http-equiv="refresh" content="0;url=javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'uppercase url prefix' => ['<meta http-equiv="refresh" content="0; URL=javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'comma separator' => ['<meta http-equiv="refresh" content="0,url=javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'surrounding spaces' => ['<meta http-equiv="refresh" content="  0 ; url=JaVaScRiPt:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'encoded scheme' => ['<meta http-equiv="refresh" content="0;url=&#106;avascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'data URI' => ['<meta http-equiv="refresh" content="0;url=data:text/html,x">', '<meta http-equiv="refresh">'];
        yield 'without url prefix' => ['<meta http-equiv="refresh" content="0;javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'uppercase http-equiv' => ['<meta http-equiv="REFRESH" content="0;url=javascript:alert(1)">', '<meta http-equiv="REFRESH">'];
        yield 'quoted URL' => ['<meta http-equiv="refresh" content="0;url=\'javascript:alert(1)\'">', '<meta http-equiv="refresh">'];
        yield 'newline before the URL' => ['<meta http-equiv="refresh" content="0;url=&#10;javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'newline after the separator' => ['<meta http-equiv="refresh" content="0;&#10;javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'whitespace separator' => ['<meta http-equiv="refresh" content="0 url=javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'whitespace separator without url prefix' => ['<meta http-equiv="refresh" content="0 javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'fractional delay' => ['<meta http-equiv="refresh" content="0.5;url=javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'fractional delay with whitespace separator' => ['<meta http-equiv="refresh" content="1.5 url=javascript:alert(1)">', '<meta http-equiv="refresh">'];
        yield 'quoted URL after spaces' => ['<meta http-equiv="refresh" content="0; url = \'javascript:alert(1)\'">', '<meta http-equiv="refresh">'];
        yield 'spaces around the equal sign' => ['<meta http-equiv="refresh" content="0;url = javascript:alert(1)">', '<meta http-equiv="refresh">'];
    }

    public function testOtherMetaContentIsNotAffected(): void
    {
        $markup = '<meta name="description" content="0;url=javascript:alert(1)">';

        $this->assertSame($markup, new HtmlSanitizer()->sanitize($markup));
    }

    public function testUnsafeSchemesAreRemovedFromLinks(): void
    {
        $html = new HtmlSanitizer()->sanitize(
            '<a href="javascript:alert(1)">a</a><a href="data:text/html,x">b</a><a href="//evil.test">c</a><a href="mailto:me@example.test">d</a>',
        );

        $this->assertSame('<a>a</a><a>b</a><a>c</a><a href="mailto:me@example.test">d</a>', $html);
    }

    public function testExternalUrisCanBeDisallowed(): void
    {
        $htmlSanitizer = new HtmlSanitizer()->disallowExternalUris();

        $this->assertSame(
            '<a>external</a><a href="/local">local</a><img>',
            $htmlSanitizer->sanitize('<a href="https://example.test">external</a><a href="/local">local</a><img src="https://example.test/x.png">'),
        );
    }

    public function testDisallowedExternalUrisAreInheritedByEmbeddedSvg(): void
    {
        $html = new HtmlSanitizer()->disallowExternalUris()->sanitize(
            '<svg><a href="https://example.test"><text>x</text></a><a href="#local"><text>y</text></a></svg>',
        );

        $this->assertStringNotContainsString('example.test', $html);
        $this->assertStringContainsString('#local', $html);
    }

    public function testDisallowedElementsCanBeEscaped(): void
    {
        $htmlSanitizer = new HtmlSanitizer()->sanitizeElementsMethod(SanitizeElementsMethod::Escape);

        $html = $htmlSanitizer->sanitize('<p>a</p><script>alert(1)</script>');

        $this->assertSame('<p>a</p>&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testEmbeddedSvgIsSanitizedWithTheSvgRules(): void
    {
        $html = new HtmlSanitizer()->sanitize(
            '<svg onload="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)"><text>x</text></a><circle r="5"/></svg>',
        );

        $this->assertStringContainsString('<circle', $html);
        $this->assertStringNotContainsString('onload', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function testSmilAnimationsCannotSetUriAttributesOfEmbeddedSvg(): void
    {
        $html = new HtmlSanitizer()->sanitize(
            '<svg><a><animate attributeName="href" values="javascript:alert(1)"/><text>x</text></a></svg>',
        );

        $this->assertStringNotContainsString('attributeName', $html);
    }

    public function testInvalidUnicodeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid data to sanitize');

        new HtmlSanitizer()->sanitize("<p>\xff</p>");
    }

    public function testEmptyStringIsAccepted(): void
    {
        $this->assertSame('', new HtmlSanitizer()->sanitize(''));
    }

    /**
     * @param Closure(int): string $html
     */
    #[DataProvider('growingInputProvider')]
    public function testLongInputsAreProcessedInLinearTime(Closure $html): void
    {
        // A four times longer input takes about four times as long in linear time, and sixteen times in quadratic time
        $ratio = $this->sanitizationTime($html(800_000)) / $this->sanitizationTime($html(200_000));

        $this->assertLessThan(8, $ratio);
    }

    /**
     * @return iterable<string, array{Closure(int): string}>
     */
    public static function growingInputProvider(): iterable
    {
        yield 'srcset' => [static fn(int $length): string => '<img srcset="' . str_repeat('1', $length) . ' !">'];
        yield 'meta refresh' => [static fn(int $length): string => '<meta http-equiv="refresh" content="0' . str_repeat(' ', $length) . 'x' . str_repeat(' ', $length) . '">'];
    }

    #[DataProvider('svgStyleMarkupProvider')]
    public function testMarkupInsideSvgStyleIsRemoved(string $html): void
    {
        $output = new HtmlSanitizer()->sanitize($html);

        $this->assertStringNotContainsString('onerror', $output);
        $this->assertStringNotContainsString('onload', $output);
        $this->assertStringNotContainsString('srcdoc', $output);
        $this->assertStringNotContainsString('formaction', $output);
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function svgStyleMarkupProvider(): Iterator
    {
        yield 'img' => ['<svg><style><img src=x onerror=alert(1)></style></svg>'];
        yield 'div' => ['<svg><style><div><img src=x onerror=alert(1)></div></style></svg>'];
        yield 'body' => ['<svg><style><body onload=alert(1)></style></svg>'];
        yield 'button' => ['<svg><style><form><button formaction=javascript:alert(1)></style></svg>'];
        yield 'iframe' => ['<svg><style><iframe srcdoc="<script>alert(1)</script>"></style></svg>'];
        yield 'end tag' => ['<svg><style></p><img src=x onerror=alert(1)></style></svg>'];
        yield 'comment' => ['<svg><style><!--><img src=x onerror=alert(1)></style></svg>'];
        yield 'cdata' => ['<svg><style><![CDATA[<img src=x onerror=alert(1)>]]></style></svg>'];
        yield 'bogus comment' => ['<svg><style><?x><img src=x onerror=alert(1)></style></svg>'];
        yield 'unclosed tag' => ['<svg><style><img src=x onerror=alert(1) </style></svg>'];
    }

    public function testSvgStyleWithoutMarkupIsPreserved(): void
    {
        $html = '<svg><style>.a{fill:red}</style></svg>';

        $this->assertStringContainsString('<style>.a{fill:red}</style>', new HtmlSanitizer()->sanitize($html));
    }

    public function testSvgStyleWithLessThanCharacterAsTextIsPreserved(): void
    {
        $html = new HtmlSanitizer()->sanitize('<svg><style>a[title="<"]{fill:red}b[title="a < 1"]{fill:blue}</style></svg>');

        $this->assertSame('<svg><style>a[title="&lt;"]{fill:red}b[title="a &lt; 1"]{fill:blue}</style></svg>', $html);
    }

    public function testSvgStyleWithCdataWrapperIsConvertedToText(): void
    {
        $html = new HtmlSanitizer()->sanitize('<svg><style><![CDATA[.a > b{fill:red}]]></style></svg>');

        $this->assertSame('<svg><style>.a &gt; b{fill:red}</style></svg>', $html);
    }

    public function testMarkupHiddenByCommentInSvgStyleIsSanitized(): void
    {
        $output = new HtmlSanitizer()->sanitize('<svg><style><!--><img src=x onerror=alert(1)>--></style></svg>');

        // Like browsers, the comment ends at `<!-->` and the image closes the SVG
        $this->assertSame('<svg><style><!----></style></svg><img src="x">--&gt;', $output);
    }

    #[DataProvider('unterminatedCdataProvider')]
    public function testSvgStyleWithUnterminatedCdataIsRemoved(string $html): void
    {
        $output = new HtmlSanitizer()->sanitize($html);

        $this->assertStringNotContainsString('<style', $output);
        $this->assertStringNotContainsString('<![CDATA[', $output);
    }

    /**
     * @return Generator<string, array{string}>
     */
    public static function unterminatedCdataProvider(): Generator
    {
        yield 'terminator in attribute' => ['<svg><style><![CDATA[</style></svg><p title="]]><img src=x onerror=alert(1)>">x</p>'];
        yield 'nested opener' => ['<svg><style><![CDATA[a<![CDATA[b]]><img src=x onerror=alert(1)></style></svg>'];
    }

    public function testMarkupAfterOversizedCdataInSvgStyleIsSanitized(): void
    {
        $output = new HtmlSanitizer()->sanitize('<svg><style><![CDATA[' . str_repeat('a', 1_500_000) . ']]><img src=x onerror=alert(1)></style></svg>');

        $this->assertStringEndsWith('</style></svg><img src="x">', $output);
    }

    public function testHarmlessCommentInsideSvgIsPreserved(): void
    {
        $html = '<svg><g><!-- a note --><path d="M0 0"></path></g></svg>';

        $this->assertSame($html, new HtmlSanitizer()->sanitize($html));
    }

    public function testCdataSectionOutsideSvgIsReadAsComment(): void
    {
        $output = new HtmlSanitizer()->sanitize('<div><![CDATA[><img src=x onerror=alert(1)>]]></div>');

        $this->assertSame('<div><!--[CDATA[--><img src="x">]]&gt;</div>', $output);
    }

    public function testCdataSectionInsideSvgIsConvertedToText(): void
    {
        $output = new HtmlSanitizer()->sanitize('<svg><text><![CDATA[a < b]]></text></svg>');

        $this->assertStringNotContainsString('CDATA', $output);
        $this->assertStringContainsString('a &lt; b', $output);
    }

    /**
     * Return the shortest of several sanitization times, which is the least affected by the load of the machine
     */
    private function sanitizationTime(string $html): int
    {
        $time = PHP_INT_MAX;

        for ($i = 0; $i < 5; $i++) {
            $start = hrtime(true);
            new HtmlSanitizer()->sanitize($html);
            $time = min($time, hrtime(true) - $start);
        }

        return $time;
    }
}
