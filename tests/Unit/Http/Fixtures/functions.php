<?php

namespace Formwork\Http;

use Formwork\Tests\Unit\Http\Fixtures\NativeFunctionsFixture;

/**
 * @return list<string>
 */
function headers_list(): array
{
    return NativeFunctionsFixture::headers_list();
}

function header_remove(?string $name = null): void
{
    NativeFunctionsFixture::header_remove($name);
}

namespace Formwork\Http\Utils;

use Formwork\Tests\Unit\Http\Fixtures\NativeFunctionsFixture;

function headers_sent(): bool
{
    return NativeFunctionsFixture::headers_sent();
}

/**
 * @return list<string>
 */
function headers_list(): array
{
    return NativeFunctionsFixture::headers_list();
}

function header(string $header, bool $replace = true): void
{
    NativeFunctionsFixture::header($header, $replace);
}

function header_remove(?string $name = null): void
{
    NativeFunctionsFixture::header_remove($name);
}

/**
 * @param array{expires?: int, path?: string, domain?: string, secure?: bool, httponly?: bool, samesite?: 'Lax'|'lax'|'None'|'none'|'Strict'|'strict'} $options
 */
function setcookie(string $name, string $value = '', array $options = []): bool
{
    return NativeFunctionsFixture::setcookie($name, $value, $options);
}
