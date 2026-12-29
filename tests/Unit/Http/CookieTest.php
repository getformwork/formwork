<?php

namespace Formwork\Tests\Unit\Http;

use Formwork\Http\Utils\Cookie;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Http\Fixtures\NativeFunctionsFixture;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Cookie::class)]
final class CookieTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $originalCookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        NativeFunctionsFixture::keepHeaders();
    }

    protected function tearDown(): void
    {
        NativeFunctionsFixture::restore();
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    #[DataProvider('invalidNameProvider')]
    public function testInvalidCookieNamesAreRejected(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid cookie name');
        Cookie::send($name, 'value');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNameProvider(): iterable
    {
        yield 'space' => ['invalid name'];
        yield 'empty name' => [''];
        yield 'semicolon' => ['a;b'];
        yield 'equal sign' => ['a=b'];
        yield 'comma' => ['a,b'];
        yield 'slash' => ['a/b'];
        yield 'brackets' => ['a[b]'];
        yield 'control character' => ["a\nb"];
        yield 'non ASCII character' => ['caffè'];
    }

    public function testCookiesAreSentOnlyOnceWithTheirLastValue(): void
    {
        $this->assertTrue(Cookie::send('first', 'old'));
        $this->assertTrue(Cookie::send('second', 'value'));
        $this->assertTrue(Cookie::send('first', 'new'));

        $this->assertSame(['Set-Cookie: second=value', 'Set-Cookie: first=new'], NativeFunctionsFixture::headers_list());
    }

    public function testRemoveDoesNothingForUnknownCookies(): void
    {
        $this->assertFalse(Cookie::remove('unknown'));
        $this->assertSame([], NativeFunctionsFixture::headers_list());
    }

    public function testCookiesNotReceivedYetAreRemovedWithoutSendingThem(): void
    {
        Cookie::send('first', 'value');
        Cookie::send('second', 'value');

        $this->assertTrue(Cookie::remove('first'));
        $this->assertSame(['Set-Cookie: second=value'], NativeFunctionsFixture::headers_list());
    }

    public function testReceivedCookiesAreRemovedByLettingThemExpire(): void
    {
        $_COOKIE['received'] = 'value';

        foreach (['received' => false, 'unknown' => true] as $name => $forceSend) {
            NativeFunctionsFixture::keepHeaders();

            $this->assertTrue(Cookie::remove($name, forceSend: $forceSend));

            [$header] = NativeFunctionsFixture::headers_list();
            $this->assertStringStartsWith("Set-Cookie: {$name}=; expires=", $header);
            $this->assertLessThan(time(), strtotime(explode('expires=', $header)[1]));
        }
    }

    public function testRemoveValidatesTheNameToo(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid cookie name "invalid name", unexpected character " " at position 7');
        Cookie::remove('invalid name');
    }
}
