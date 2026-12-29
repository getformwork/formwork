<?php

namespace Formwork\Tests\Unit\Http\Fixtures;

/**
 * Keeps the headers sent by a test, as PHP does not keep them when it runs from the command line
 */
final class NativeFunctionsFixture
{
    private static bool $enabled = false;

    private static bool $headersSent = false;

    private static ?string $status = null;

    /**
     * @var list<string>
     */
    private static array $headers = [];

    /**
     * Keep the headers from now on, until they are restored
     */
    public static function keepHeaders(): void
    {
        self::restore();
        self::$enabled = true;
    }

    /**
     * Go back to the functions of PHP
     */
    public static function restore(): void
    {
        self::$enabled = false;
        self::$headersSent = false;
        self::$status = null;
        self::$headers = [];
    }

    /**
     * Behave as if the headers had already been sent
     */
    public static function markHeadersAsSent(): void
    {
        self::$headersSent = true;
    }

    /**
     * Get the last status line sent
     */
    public static function status(): ?string
    {
        return self::$status;
    }

    public static function headers_sent(): bool
    {
        return self::$enabled ? self::$headersSent : headers_sent();
    }

    /**
     * @return list<string>
     */
    public static function headers_list(): array
    {
        return self::$enabled ? self::$headers : headers_list();
    }

    public static function header(string $header, bool $replace = true): void
    {
        if (!self::$enabled) {
            header($header, $replace);
            return;
        }

        if (str_starts_with($header, 'HTTP/')) {
            self::$status = $header;
            return;
        }

        if ($replace) {
            self::header_remove(explode(':', $header, 2)[0]);
        }

        self::$headers[] = $header;
    }

    public static function header_remove(?string $name = null): void
    {
        if (!self::$enabled) {
            header_remove($name);
            return;
        }

        self::$headers = $name === null ? [] : array_values(array_filter(
            self::$headers,
            static fn(string $header): bool => strcasecmp(explode(':', $header, 2)[0], $name) !== 0,
        ));
    }

    /**
     * @param array{expires?: int, path?: string, domain?: string, secure?: bool, httponly?: bool, samesite?: 'Lax'|'lax'|'None'|'none'|'Strict'|'strict'} $options
     */
    public static function setcookie(string $name, string $value = '', array $options = []): bool
    {
        if (!self::$enabled) {
            return setcookie($name, $value, $options);
        }

        $expires = $options['expires'] ?? 0;
        self::header("Set-Cookie: {$name}={$value}" . ($expires > 0 ? '; expires=' . gmdate('D, d M Y H:i:s \G\M\T', $expires) : ''), replace: false);
        return true;
    }
}
