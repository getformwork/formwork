<?php

namespace Formwork\Tests\Unit\Http;

use Formwork\Http\ResponseStatus;
use Formwork\Http\Utils\Header;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Http\Fixtures\NativeFunctionsFixture;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

#[CoversClass(Header::class)]
final class ResponseHeaderUtilsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        NativeFunctionsFixture::keepHeaders();
    }

    protected function tearDown(): void
    {
        NativeFunctionsFixture::restore();
        parent::tearDown();
    }

    public function testStatusesAreSentWithTheProtocolOfTheRequest(): void
    {
        $protocol = $_SERVER['SERVER_PROTOCOL'] ?? null;

        try {
            unset($_SERVER['SERVER_PROTOCOL']);
            Header::notFound();
            $this->assertSame('HTTP/1.1 404 Not Found', NativeFunctionsFixture::status());

            $_SERVER['SERVER_PROTOCOL'] = 'HTTP/2';
            Header::sendStatus(ResponseStatus::OK);
            $this->assertSame('HTTP/2 200 OK', NativeFunctionsFixture::status());
        } finally {
            if ($protocol !== null) {
                $_SERVER['SERVER_PROTOCOL'] = $protocol;
            } else {
                unset($_SERVER['SERVER_PROTOCOL']);
            }
        }
    }

    public function testHeadersReplaceTheOnesWithTheSameNameUnlessTheyAreKept(): void
    {
        Header::contentType('text/plain');
        Header::contentType('text/html');
        Header::send('Link', ' <a> ');
        Header::send('Link', '<b>', replace: false);

        $this->assertSame(['Content-Type: text/html', 'Link: <a>', 'Link: <b>'], NativeFunctionsFixture::headers_list());
    }

    public function testRedirectFailsIfTheHeadersHaveAlreadyBeenSent(): void
    {
        NativeFunctionsFixture::markHeadersAsSent();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Cannot send Location header, HTTP headers already sent');

        Header::redirect('/next');
    }

    public function testRedirectRejectsNonRedirectionStatuses(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('only 3XX statuses are allowed');
        Header::redirect('/next', ResponseStatus::OK);
    }

    /**
     * @param array<int|string, string> $data
     */
    #[DataProvider('makeProvider')]
    public function testMakeJoinsValuesAndParameters(array $data, string $expected): void
    {
        $this->assertSame($expected, Header::make($data));
    }

    /**
     * @return iterable<string, array{array<int|string, string>, string}>
     */
    public static function makeProvider(): iterable
    {
        yield 'no data' => [[], ''];
        yield 'single value' => [['text/html'], 'text/html'];
        yield 'value with a parameter' => [['application/json', 'charset' => 'utf-8'], 'application/json; charset=utf-8'];
        yield 'several parameters' => [['attachment', 'filename' => 'sample.txt', 'size' => '12'], 'attachment; filename=sample.txt; size=12'];
        yield 'parameters before values' => [['a' => 'b', 'c'], 'a=b; c'];
    }
}
