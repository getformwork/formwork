<?php

namespace Formwork\Tests\Unit\Http;

use Formwork\Http\Files\UploadedFile;
use Formwork\Http\Request;
use Formwork\Http\RequestMethod;
use Formwork\Http\RequestType;
use Formwork\Http\Session\Session;
use Formwork\Tests\TestCase;
use Iterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(Request::class)]
final class RequestTest extends TestCase
{
    #[DataProvider('rootProvider')]
    public function testRootIsTheDirectoryContainingTheFrontController(
        string $scriptName,
        string $expectedRoot,
    ): void {
        $request = $this->request(['SCRIPT_NAME' => $scriptName]);

        $this->assertSame($expectedRoot, $request->root());
    }

    /**
     * @return Iterator<string, array{scriptName: string, expectedRoot: string}>
     */
    public static function rootProvider(): Iterator
    {
        yield 'document root' => [
            'scriptName'   => '/index.php',
            'expectedRoot' => '/',
        ];
        yield 'nested application' => [
            'scriptName'   => '/formwork/index.php',
            'expectedRoot' => '/formwork/',
        ];
        yield 'absolute cli script path' => [
            'scriptName'   => '/project/vendor/bin/phpunit',
            'expectedRoot' => '/project/vendor/bin/',
        ];
        yield 'missing script name' => [
            'scriptName'   => '',
            'expectedRoot' => '/',
        ];
    }

    public function testUriRemovesTheScriptDirectoryFromTheRequestUri(): void
    {
        $request = $this->request([
            'SCRIPT_NAME' => '/formwork/index.php',
            'REQUEST_URI' => '/formwork/about',
        ]);

        $this->assertSame('/about', $request->uri());
    }

    #[DataProvider('encodedUriProvider')]
    public function testUriPathIsDecodedKeepingItsStructure(string $requestUri, string $expected): void
    {
        $request = $this->request(['SCRIPT_NAME' => '/index.php', 'REQUEST_URI' => $requestUri]);

        $this->assertSame($expected, $request->uri());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function encodedUriProvider(): iterable
    {
        yield 'spaces and accented letters' => ['/my%20page/%C3%A8/', '/my page/è/'];
        yield 'an encoded slash' => ['/a%2Fb/', '/a%2Fb/'];
        yield 'an encoded question mark' => ['/a%3Fb/', '/a%3Fb/'];
        yield 'an encoded hash' => ['/photo%20%231.png', '/photo %231.png'];
        yield 'an encoded ampersand in the query' => ['/search/?q=a%26b', '/search/?q=a%26b'];
        yield 'an encoded question mark in the query' => ['/search/?q=what%3F', '/search/?q=what%3F'];
    }

    public function testUriIsPreservedWhenItDoesNotStartWithTheRequestRoot(): void
    {
        $request = $this->request([
            'SCRIPT_NAME' => '/formwork/index.php',
            'REQUEST_URI' => '/about',
        ]);

        $this->assertSame('/about', $request->uri());
    }

    public function testAbsoluteUriCombinesTheBaseUriAndTheNormalizedRequestUri(): void
    {
        $request = $this->request([
            'SCRIPT_NAME' => '/formwork/index.php',
            'REQUEST_URI' => '/formwork/about',
            'SERVER_NAME' => 'example.test',
            'SERVER_PORT' => '8080',
        ]);

        $this->assertSame('http://example.test:8080/formwork/about', $request->absoluteUri());
    }

    public function testBaseUriIncludesTheApplicationRoot(): void
    {
        $request = $this->request([
            'SCRIPT_NAME' => '/formwork/index.php',
            'SERVER_NAME' => 'Example.test',
            'SERVER_PORT' => '80',
        ]);

        $this->assertSame('http://example.test/formwork/', $request->baseUri());
    }

    public function testBaseUriOfAnInstallationInTheDocumentRootHasNoDoubleSlash(): void
    {
        $request = $this->request([
            'SCRIPT_NAME' => '/index.php',
            'SERVER_NAME' => 'example.test',
            'SERVER_PORT' => '80',
        ]);

        $this->assertSame('http://example.test/', $request->baseUri());
    }

    public function testAbsoluteUriOfAnInstallationInTheDocumentRootHasNoDoubleSlash(): void
    {
        $request = $this->request([
            'SCRIPT_NAME' => '/index.php',
            'REQUEST_URI' => '/about/',
            'SERVER_NAME' => 'example.test',
            'SERVER_PORT' => '80',
        ]);

        $this->assertSame('http://example.test/about/', $request->absoluteUri());
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('absoluteUriProvider')]
    public function testAbsoluteUriUsesTheHostVisitedByTheClient(array $server, string $expected): void
    {
        $request = $this->request([
            'SCRIPT_NAME' => '/index.php',
            'REQUEST_URI' => '/about/',
            'HTTP_HOST'   => 'example.test',
            'SERVER_PORT' => '80',
            'REMOTE_ADDR' => '10.0.0.10',
            ...$server,
        ]);
        $request->setTrustedProxies(['10.0.0.10']);

        $this->assertSame($expected, $request->absoluteUri());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function absoluteUriProvider(): iterable
    {
        yield 'a server without a name' => [['SERVER_NAME' => ''], 'http://example.test/about/'];
        yield 'a server with a placeholder as name' => [['SERVER_NAME' => '_'], 'http://example.test/about/'];
        yield 'an invalid host' => [['SERVER_NAME' => '_', 'HTTP_HOST' => 'my_site.test'], 'http://_/about/'];
        yield 'a proxy which forwards only the scheme' => [['SERVER_NAME' => 'example.test', 'HTTP_X_FORWARDED_PROTO' => 'https'], 'https://example.test/about/'];
        yield 'a proxy which forwards everything' => [['SERVER_NAME' => 'internal.test', 'HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_X_FORWARDED_HOST' => 'public.test', 'HTTP_X_FORWARDED_PORT' => '8443'], 'https://public.test:8443/about/'];
    }

    public function testAnEmptyHttpsValueIsNotASecureConnection(): void
    {
        $this->assertFalse($this->request(['HTTPS' => ''])->isSecure());
        $this->assertTrue($this->request(['HTTPS' => '1'])->isSecure());
    }

    public function testTheQueryStringIsNotNormalizedLikeAPath(): void
    {
        $request = $this->request(['SCRIPT_NAME' => '/index.php', 'REQUEST_URI' => '/blog//a/?from=https://example.test/b/../c']);

        $this->assertSame('/blog/a/?from=https://example.test/b/../c', $request->uri());
    }

    public function testBasicAccessorsExposeMethodServerAndRequestHeaders(): void
    {
        $request = $this->request([
            'REQUEST_METHOD'       => 'GET',
            'SERVER_PROTOCOL'      => 'HTTP/2',
            'REMOTE_ADDR'          => '192.0.2.10',
            'CONTENT_LENGTH'       => '42',
            'QUERY_STRING'         => 'page=2',
            'HTTP_REFERER'         => 'https://example.test/source/',
            'HTTP_USER_AGENT'      => 'RequestTest/1.0',
            'HTTP_ACCEPT'          => 'text/html, application/json;q=0.8',
            'HTTP_ACCEPT_ENCODING' => 'gzip, br;q=0.5',
            'HTTP_ACCEPT_LANGUAGE' => 'it-IT, en;q=0.7',
        ]);

        $this->assertSame(RequestMethod::GET, $request->method());
        $this->assertSame('HTTP/2', $request->protocol());
        $this->assertSame('192.0.2.10', $request->ip());
        $this->assertSame(42, $request->contentLength());
        $this->assertSame('https://example.test/source/', $request->referer());
        $this->assertSame('RequestTest/1.0', $request->userAgent());
        $this->assertSame('page=2', $request->content());
        $this->assertSame('text/html', array_key_first($request->mimeTypes()));
        $this->assertEqualsWithDelta(0.8, $request->mimeTypes()['application/json'], PHP_FLOAT_EPSILON);
        $this->assertSame(['gzip' => 1.0, 'br' => 0.5], $request->encodings());
        $this->assertSame(['it-IT' => 1.0, 'en' => 0.7], $request->languages());
        $this->assertSame('GET', $request->server()->get('REQUEST_METHOD'));
        $this->assertSame('RequestTest/1.0', $request->headers()->get('User-Agent'));
    }

    public function testInputQueryCookiesAndHeaderKeysAreDecodedAndNormalized(): void
    {
        $request = $this->request(
            [
                'HTTP_X_CUSTOM_HEADER' => 'value',
            ],
            ['user%5Bname%5D' => 'Test User', 'tags' => ['a%20b' => 'x', 'c' => 'y']],
            ['page%5Bnumber%5D' => '2'],
            ['cookie%5Bname%5D' => 'session'],
        );

        $this->assertSame(['user[name]' => 'Test User', 'tags' => ['a b' => 'x', 'c' => 'y']], $request->input()->toArray());
        $this->assertSame(['page[number]' => '2'], $request->query()->toArray());
        $this->assertSame(['cookie%5Bname%5D' => 'session'], $request->cookies()->toArray());
        $this->assertSame('value', $request->headers()->get('X-Custom-Header'));
        $this->assertNull($request->headers()->get('x_custom_header'));
    }

    public function testServerNameTakesPrecedenceOverTheServerAddress(): void
    {
        $this->assertSame('example.test', $this->request(['SERVER_NAME' => 'example.test', 'SERVER_ADDR' => '192.0.2.1'])->host());
    }

    public function testHostIsNormalizedAndInvalidHostsAreRejected(): void
    {
        $request = $this->request(['SERVER_NAME' => ' Example.TEST:8080 ']);

        $this->assertSame('example.test', $request->host());
        $this->assertSame(80, $request->port());

        $ipv6Request = $this->request(['SERVER_NAME' => '[2001:db8::1]:8080']);

        $this->assertSame('[2001:db8::1]', $ipv6Request->host());

        $invalidRequest = $this->request(['SERVER_NAME' => 'not a valid host']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid host: "not a valid host"');
        $invalidRequest->host();
    }

    #[DataProvider('hostileHostProvider')]
    public function testHostHeaderWithPathOrControlCharactersIsRejected(string $host): void
    {
        $request = $this->request(['HTTP_HOST' => $host]);

        $this->expectException(UnexpectedValueException::class);

        $request->host();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hostileHostProvider(): iterable
    {
        yield 'parent directory' => ['..'];
        yield 'current directory' => ['.'];
        yield 'relative traversal' => ['../../nonexistent/secret'];
        yield 'traversal inside the name' => ['host/../x'];
        yield 'backslash traversal' => ['..\..\x'];
        yield 'encoded traversal' => ['%2e%2e%2f%2e%2e%2fetc'];
        yield 'absolute path' => ['/nonexistent/secret'];
        yield 'path after the host' => ['example.test/path'];
        yield 'userinfo' => ['user@example.test'];
        yield 'query string' => ['ex?ample'];
        yield 'fragment' => ['a#b'];
        yield 'multiple ports' => ['exa:mple:80'];
        yield 'empty port' => ['example.test:'];
        yield 'non numeric port' => ['example.test:abc'];
        yield 'leading dot' => ['.example.test'];
        yield 'leading hyphen' => ['-example.test'];
        yield 'empty label' => ['a..b'];
        yield 'underscore' => ['a_b.test'];
        yield 'whitespace inside' => ['a b'];
        yield 'null byte' => ["a\0b"];
        yield 'newline' => ["a\nb"];
        yield 'comma separated hosts' => ['a.test, b.test'];
        yield 'wildcard' => ['*'];
        yield 'empty' => [''];
        yield 'label longer than 63 characters' => [str_repeat('a', 64) . '.test'];
        yield 'invalid IPv6' => ['[zz]'];
        yield 'non ASCII name' => ['пример.рф'];
    }

    #[DataProvider('validHostProvider')]
    public function testValidHostHeadersAreNormalized(string $host, string $expected): void
    {
        $this->assertSame($expected, $this->request(['HTTP_HOST' => $host])->host());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validHostProvider(): iterable
    {
        yield 'hostname' => ['example.test', 'example.test'];
        yield 'uppercase' => ['EXAMPLE.Test', 'example.test'];
        yield 'surrounding whitespace' => ['  example.test  ', 'example.test'];
        yield 'port' => ['example.test:8080', 'example.test'];
        yield 'subdomain' => ['sub.example.test', 'sub.example.test'];
        yield 'hyphen' => ['my-site.example.test', 'my-site.example.test'];
        yield 'localhost' => ['localhost', 'localhost'];
        yield 'IPv4' => ['192.0.2.1', '192.0.2.1'];
        yield 'IPv4 with a port' => ['192.0.2.1:8080', '192.0.2.1'];
        yield 'IPv6' => ['[2001:db8::1]', '[2001:db8::1]'];
        yield 'IPv6 with a port' => ['[2001:db8::1]:8080', '[2001:db8::1]'];
        yield 'punycode' => ['xn--e1afmkfd.xn--p1ai', 'xn--e1afmkfd.xn--p1ai'];
    }

    public function testHostIsMissingWithoutHeaderAndServerData(): void
    {
        $this->assertNull(new Request(server: ['REQUEST_METHOD' => 'GET'])->host());
    }

    public function testHostHeaderTakesPrecedenceOverServerName(): void
    {
        $request = $this->request(['HTTP_HOST' => 'header.test', 'SERVER_NAME' => 'server.test']);

        $this->assertSame('header.test', $request->host());
    }

    public function testInvalidHostHeaderIsNotReplacedByTheServerName(): void
    {
        $request = $this->request(['HTTP_HOST' => '../../etc', 'SERVER_NAME' => 'server.test']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid host: "../../etc"');
        $request->host();
    }

    public function testTrustedForwardedHeadersOverrideConnectionMetadata(): void
    {
        $request = $this->request([
            'REMOTE_ADDR'    => '10.0.0.10',
            'HTTP_FORWARDED' => 'for=203.0.113.9;host=Another.Example.test:8443;proto=https;port=8443',
            'SERVER_NAME'    => 'internal.test',
            'SERVER_PORT'    => '80',
            'HTTPS'          => 'off',
        ]);
        $request->setTrustedProxies(['10.0.0.10']);

        $this->assertTrue($request->isFromTrustedProxy());
        $this->assertSame('203.0.113.9', $request->ip());
        $this->assertSame('another.example.test', $request->host());
        $this->assertSame(8443, $request->port());
        $this->assertTrue($request->isSecure());
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('forwardedForProvider')]
    public function testClientAddressIsTheRightmostForwardedOneThatIsNotOfATrustedProxy(array $headers, string $expected): void
    {
        $request = $this->request(['REMOTE_ADDR' => '10.0.0.10', ...$headers]);
        $request->setTrustedProxies(['10.0.0.10', '10.0.0.20']);

        $this->assertSame($expected, $request->ip());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function forwardedForProvider(): iterable
    {
        yield 'an address added by the client' => [['HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.7'], '203.0.113.7'];
        yield 'an address added by the client to Forwarded' => [['HTTP_FORWARDED' => 'for=1.2.3.4, for=203.0.113.7'], '203.0.113.7'];
        yield 'a chain of trusted proxies' => [['HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.7, 10.0.0.20'], '203.0.113.7'];
        yield 'an IPv4 address with port' => [['HTTP_FORWARDED' => 'for="192.0.2.43:8080"'], '192.0.2.43'];
        yield 'an IPv6 address with port' => [['HTTP_FORWARDED' => 'for="[2001:db8::1]:4711"'], '2001:db8::1'];
        yield 'an IPv6 address without port' => [['HTTP_FORWARDED' => 'for="[2001:db8::1]"'], '2001:db8::1'];
        // The address of the proxy is used when the one of the client is unknown
        yield 'an unknown address' => [['HTTP_FORWARDED' => 'for=unknown'], '10.0.0.10'];
        yield 'an obfuscated address' => [['HTTP_FORWARDED' => 'for=_hidden'], '10.0.0.10'];
        yield 'an address before an unknown one' => [['HTTP_FORWARDED' => 'for=1.2.3.4, for=unknown'], '10.0.0.10'];
        yield 'an invalid address' => [['HTTP_X_FORWARDED_FOR' => 'not-an-address'], '10.0.0.10'];
    }

    public function testUntrustedForwardedHeadersAreIgnored(): void
    {
        $request = $this->request([
            'REMOTE_ADDR'    => '192.0.2.10',
            'HTTP_FORWARDED' => 'for=203.0.113.9;host=public.test;proto=https;port=8443',
            'SERVER_NAME'    => 'internal.test',
            'SERVER_PORT'    => '8080',
            'HTTPS'          => 'off',
        ]);

        $this->assertFalse($request->isFromTrustedProxy());
        $this->assertSame('192.0.2.10', $request->ip());
        $this->assertSame('internal.test', $request->host());
        $this->assertSame(8080, $request->port());
        $this->assertFalse($request->isSecure());
    }

    public function testXForwardedHeadersAreUsedForTrustedProxies(): void
    {
        $request = $this->request([
            'REMOTE_ADDR'            => '10.0.0.10',
            'HTTP_X_FORWARDED_FOR'   => '203.0.113.9',
            'HTTP_X_FORWARDED_HOST'  => 'public.test:9443',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_PORT'  => '9443',
            'SERVER_NAME'            => 'internal.test',
            'SERVER_PORT'            => '80',
        ]);
        $request->setTrustedProxies(['10.0.0.10']);

        $this->assertSame('203.0.113.9', $request->ip());
        $this->assertSame('public.test', $request->host());
        $this->assertSame(9443, $request->port());
        $this->assertTrue($request->isSecure());
    }

    public function testSecurityLocalhostAndRequestTypeAreDetected(): void
    {
        $request = $this->request([
            'REMOTE_ADDR'           => '127.0.0.1',
            'HTTPS'                 => 'on',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $this->assertTrue($request->isSecure());
        $this->assertTrue($request->isLocalhost());
        $this->assertTrue($request->isXmlHttpRequest());
        $this->assertSame(RequestType::XmlHttpRequest, $request->type());

        $regular = $this->request(['REMOTE_ADDR' => '192.0.2.10', 'HTTPS' => 'off']);

        $this->assertFalse($regular->isSecure());
        $this->assertFalse($regular->isLocalhost());
        $this->assertFalse($regular->isXmlHttpRequest());
        $this->assertSame(RequestType::Http, $regular->type());
    }

    public function testNonGetContentIsNullWhenTheRequestBodyIsEmpty(): void
    {
        $request = $this->request(['REQUEST_METHOD' => 'POST']);

        $this->assertNull($request->content());
    }

    #[DataProvider('refererProvider')]
    public function testRefererIsValidatedAgainstTheCurrentOriginAndPath(?string $referer, string $path, bool $expected): void
    {
        $request = $this->request(array_filter([
            'SCRIPT_NAME'  => '/index.php',
            'REQUEST_URI'  => '/current',
            'SERVER_NAME'  => 'example.test',
            'HTTP_REFERER' => $referer,
        ], static fn(?string $value): bool => $value !== null));

        $this->assertSame($expected, $request->validateReferer($path));
    }

    /**
     * @return iterable<string, array{?string, string, bool}>
     */
    public static function refererProvider(): iterable
    {
        yield 'page under the path' => ['http://example.test/admin/users?tab=active', '/admin', true];
        yield 'path root with trailing slash' => ['http://example.test/admin/', '/admin', true];
        yield 'path without leading slash' => ['http://example.test/admin/users', 'admin', true];
        yield 'default path accepts any page of the site' => ['http://example.test/anything', '/', true];
        yield 'different path' => ['http://example.test/admin/users', '/panel', false];
        yield 'path sharing only a prefix' => ['http://example.test/admin-evil/users', '/admin', false];
        yield 'different host' => ['http://evil.test/admin/users', '/admin', false];
        yield 'host containing the current one' => ['http://example.test.evil.test/admin/users', '/admin', false];
        yield 'different scheme' => ['https://example.test/admin/users', '/admin', false];
        yield 'missing referer' => [null, '/admin', false];
    }

    public function testUploadedFilesAreNormalizedIntoUploadedFileObjects(): void
    {
        $request = $this->request(
            [],
            [],
            [],
            [],
            [
                'avatar%5Bimage%5D' => [
                    'name'      => 'avatar.png',
                    'full_path' => 'avatar.png',
                    'type'      => 'image/png',
                    'tmp_name'  => '/tmp/php-avatar',
                    'error'     => UPLOAD_ERR_OK,
                    'size'      => '12',
                ],
                'documents' => [
                    'name'      => ['first.txt', 'second.txt'],
                    'full_path' => ['first.txt', 'second.txt'],
                    'type'      => ['text/plain', 'text/plain'],
                    'tmp_name'  => ['/tmp/php-first', '/tmp/php-second'],
                    'error'     => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE],
                    'size'      => ['10', '0'],
                ],
            ],
        );

        $avatar = $request->files()->get('avatar[image]');
        $documents = $request->files()->get('documents');

        $this->assertInstanceOf(UploadedFile::class, $avatar);
        $this->assertSame('avatar[image]', $avatar->fieldName());
        $this->assertSame('avatar.png', $avatar->clientName());
        $this->assertSame(12, $avatar->size());
        $this->assertTrue($avatar->isUploaded());
        $this->assertIsArray($documents);
        $this->assertCount(2, $documents);
        $this->assertSame(
            ['first.txt', 'first.txt', 'text/plain', '/tmp/php-first', UPLOAD_ERR_OK, 10],
            [$documents[0]->clientName(), $documents[0]->clientFullPath(), $documents[0]->clientMimeType(), $documents[0]->tempPath(), $documents[0]->error(), $documents[0]->size()],
        );
        $this->assertSame('second.txt', $documents[1]->clientName());
        $this->assertTrue($documents[1]->isEmpty());
        $this->assertCount(3, $request->files()->getAll());
    }

    public function testNestedUploadedFilesOfDifferentFieldsArePreserved(): void
    {
        // Like PHP builds `$_FILES` for the fields `form[a][]`, `form[b][]` and `form[c]`
        $form = [
            'name'      => ['a' => ['a1.txt', 'a2.txt'], 'b' => ['b.txt'], 'c' => 'c.txt'],
            'full_path' => ['a' => ['a1.txt', 'a2.txt'], 'b' => ['b.txt'], 'c' => 'c.txt'],
            'type'      => ['a' => ['text/plain', 'text/plain'], 'b' => ['text/plain'], 'c' => 'text/plain'],
            'tmp_name'  => ['a' => ['/tmp/php-a1', '/tmp/php-a2'], 'b' => ['/tmp/php-b'], 'c' => '/tmp/php-c'],
            'error'     => ['a' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK], 'b' => [UPLOAD_ERR_OK], 'c' => UPLOAD_ERR_OK],
            'size'      => ['a' => ['1', '2'], 'b' => ['3'], 'c' => '4'],
        ];

        // Like PHP builds `$_FILES` for the fields `gallery[images][cover][]` and `gallery[images][thumbs][]`
        $gallery = [
            'name'      => ['images' => ['cover' => ['cover.png'], 'thumbs' => ['thumb.png']]],
            'full_path' => ['images' => ['cover' => ['cover.png'], 'thumbs' => ['thumb.png']]],
            'type'      => ['images' => ['cover' => ['image/png'], 'thumbs' => ['image/png']]],
            'tmp_name'  => ['images' => ['cover' => ['/tmp/php-cover'], 'thumbs' => ['/tmp/php-thumb']]],
            'error'     => ['images' => ['cover' => [UPLOAD_ERR_OK], 'thumbs' => [UPLOAD_ERR_OK]]],
            'size'      => ['images' => ['cover' => ['5'], 'thumbs' => ['6']]],
        ];

        $request = $this->request(files: ['form' => $form, 'gallery' => $gallery]);

        $formFiles = $request->files()->get('form');
        $galleryFiles = $request->files()->get('gallery');

        $this->assertIsArray($formFiles);
        $this->assertSame(['a', 'b', 'c'], array_keys($formFiles));
        $this->assertSame(['a1.txt', 'a2.txt'], array_map(static fn(UploadedFile $file): string => $file->clientName(), $formFiles['a']));
        $this->assertSame('form[a]', $formFiles['a'][0]->fieldName());
        $this->assertSame('b.txt', $formFiles['b'][0]->clientName());
        $this->assertInstanceOf(UploadedFile::class, $formFiles['c']);
        $this->assertSame('form[c]', $formFiles['c']->fieldName());

        $this->assertIsArray($galleryFiles);
        $this->assertSame(['cover', 'thumbs'], array_keys($galleryFiles['images']));
        $this->assertSame('cover.png', $galleryFiles['images']['cover'][0]->clientName());
        $this->assertSame('gallery[images][thumbs]', $galleryFiles['images']['thumbs'][0]->fieldName());

        // Every file is kept
        $this->assertCount(6, $request->files()->getAll());
    }

    public function testSessionIsMemoizedAndPreviousSessionIsAbsentWithoutCookie(): void
    {
        $request = $this->request();
        $session = $request->session();

        $this->assertInstanceOf(Session::class, $session);
        $this->assertSame($session, $request->session());
        $this->assertFalse($request->hasPreviousSession());

        $session->save();
    }

    public function testFromGlobalsBuildsTheRequestFromThePhpSuperglobals(): void
    {
        $superglobals = [$_SERVER, $_POST, $_GET, $_COOKIE, $_FILES];

        try {
            $_SERVER = [
                'REQUEST_METHOD' => 'POST',
                'SCRIPT_NAME'    => '/formwork/index.php',
                'REQUEST_URI'    => '/formwork/about',
                'SERVER_NAME'    => 'example.test',
                'SERVER_PORT'    => '80',
            ];
            $_POST = ['title' => 'Hello'];
            $_GET = ['page' => '2'];
            $_COOKIE = ['theme' => 'dark', 'formwork_session' => ['id' => 'value']];
            $_FILES = [];

            $request = Request::fromGlobals();
        } finally {
            [$_SERVER, $_POST, $_GET, $_COOKIE, $_FILES] = $superglobals;
        }

        $this->assertSame(RequestMethod::POST, $request->method());
        $this->assertSame('/formwork/', $request->root());
        $this->assertSame('/about', $request->uri());
        $this->assertSame(['title' => 'Hello'], $request->input()->toArray());
        $this->assertSame(['page' => '2'], $request->query()->toArray());
        $this->assertSame(['theme' => 'dark'], $request->cookies()->toArray());
        $this->assertSame([], $request->files()->getAll());
    }

    #[DataProvider('forwardedProtoProvider')]
    public function testForwardedProtoOverridesTheConnectionSchemeForTrustedProxies(string $proto, bool $expectedSecure): void
    {
        foreach ([['HTTPS' => 'on'], ['HTTPS' => 'off'], []] as $connection) {
            $request = $this->request([
                'REMOTE_ADDR'            => '10.0.0.10',
                'HTTP_X_FORWARDED_PROTO' => $proto,
            ] + $connection);
            $request->setTrustedProxies(['10.0.0.10']);

            $this->assertSame($expectedSecure, $request->isSecure(), sprintf('Forwarded proto "%s" with %s', $proto, json_encode($connection)));
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function forwardedProtoProvider(): iterable
    {
        yield 'https' => ['https', true];
        yield 'uppercase https' => ['HTTPS', true];
        yield 'on' => ['on', true];
        yield 'ssl' => ['ssl', true];
        yield 'one' => ['1', true];
        yield 'http' => ['http', false];
        yield 'off' => ['off', false];
        yield 'zero' => ['0', false];
    }

    #[DataProvider('httpsServerValueProvider')]
    public function testConnectionSecurityFollowsTheHttpsServerValue(?string $https, bool $expectedSecure): void
    {
        $request = $this->request(['REMOTE_ADDR' => '192.0.2.10'] + ($https === null ? [] : ['HTTPS' => $https]));

        $this->assertSame($expectedSecure, $request->isSecure());
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function httpsServerValueProvider(): iterable
    {
        yield 'on' => ['on', true];
        yield 'one' => ['1', true];
        yield 'off' => ['off', false];
        yield 'uppercase off' => ['OFF', false];
        yield 'missing' => [null, false];
    }

    public function testForwardedDirectiveNamesAreCaseInsensitive(): void
    {
        $request = $this->request([
            'REMOTE_ADDR'    => '10.0.0.10',
            'HTTP_FORWARDED' => 'Proto=HTTPS;Port=8443',
            'HTTPS'          => 'off',
        ]);
        $request->setTrustedProxies(['10.0.0.10']);

        $this->assertTrue($request->isSecure());
        $this->assertSame(8443, $request->port());
    }

    public function testPortDefaultsTo80WithoutServerData(): void
    {
        // The helper of the tests sets a port, so the request is created directly
        $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'SCRIPT_NAME' => '/index.php', 'SERVER_NAME' => 'example.test']);

        $this->assertSame(80, $request->port());
        $this->assertSame('http://example.test/', $request->baseUri());
    }

    public function testForwardedProtoIsIgnoredForUntrustedProxies(): void
    {
        $request = $this->request([
            'REMOTE_ADDR'            => '192.0.2.10',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTPS'                  => 'off',
        ]);
        $request->setTrustedProxies(['10.0.0.10']);

        $this->assertFalse($request->isSecure());
    }

    #[DataProvider('localhostProvider')]
    public function testLocalhostIsDetectedFromTheClientIpAddress(string $ip, bool $expected): void
    {
        $this->assertSame($expected, $this->request(['REMOTE_ADDR' => $ip])->isLocalhost());
    }

    #[DataProvider('forwardingHeaderProvider')]
    public function testRequestsForwardedByUntrustedProxiesAreNotLocalhost(string $header): void
    {
        $request = $this->request(['REMOTE_ADDR' => '127.0.0.1', $header => '203.0.113.7']);

        $this->assertTrue($request->isForwarded());
        $this->assertFalse($request->isLocalhost());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forwardingHeaderProvider(): iterable
    {
        yield 'Forwarded' => ['HTTP_FORWARDED'];
        yield 'X-Forwarded-For' => ['HTTP_X_FORWARDED_FOR'];
        yield 'X-Forwarded-Host' => ['HTTP_X_FORWARDED_HOST'];
        yield 'X-Forwarded-Proto' => ['HTTP_X_FORWARDED_PROTO'];
        yield 'X-Forwarded-Port' => ['HTTP_X_FORWARDED_PORT'];
        yield 'X-Real-IP' => ['HTTP_X_REAL_IP'];
    }

    public function testRequestsForwardedByTrustedProxiesAreLocalhostWhenTheClientIs(): void
    {
        $local = $this->request(['REMOTE_ADDR' => '10.0.0.10', 'HTTP_X_FORWARDED_FOR' => '127.0.0.1']);
        $local->setTrustedProxies(['10.0.0.10']);

        $remote = $this->request(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7']);
        $remote->setTrustedProxies(['127.0.0.1']);

        $this->assertTrue($local->isLocalhost());
        $this->assertFalse($remote->isLocalhost());
    }

    public function testRequestsWithoutForwardingHeadersAreNotForwarded(): void
    {
        $this->assertFalse($this->request(['REMOTE_ADDR' => '127.0.0.1'])->isForwarded());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function localhostProvider(): iterable
    {
        yield 'IPv4 loopback' => ['127.0.0.1', true];
        yield 'IPv6 loopback' => ['::1', true];
        yield 'other loopback address' => ['127.0.0.2', false];
        yield 'private IPv4 address' => ['192.168.1.10', false];
        yield 'documentation IPv4 address' => ['192.0.2.10', false];
        yield 'documentation IPv6 address' => ['2001:db8::1', false];
    }

    /**
     * @param array<string, string> $server
     * @param array<string, mixed>  $input
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $cookies
     * @param array<string, mixed>  $files
     */
    private function request(
        array $server = [],
        array $input = [],
        array $query = [],
        array $cookies = [],
        array $files = [],
    ): Request {
        return new Request(
            $input,
            $query,
            $cookies,
            $files,
            $server + [
                'REQUEST_METHOD' => 'GET',
                'SERVER_NAME'    => 'localhost',
                'SERVER_PORT'    => '80',
            ],
        );
    }
}
