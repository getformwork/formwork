<?php

namespace Formwork\Http;

use Formwork\Utils\Arr;
use Formwork\Utils\StaticClass;
use RuntimeException;
use UnexpectedValueException;

/**
 * Parses and combines the values of HTTP headers
 */
final class Header
{
    use StaticClass;

    /**
     * Split a header string into tokens
     *
     * For example, the header string `for=1;proto=2, for=1212;proto=343, for=12;proto` becomes the array:
     * `[[['for', 1], ['proto', 2], [['for', 1212], ['proto', 343]], [['for', 12], ['proto', true]]];`
     *
     * @throws RuntimeException If the header cannot be split due to a regex error
     *
     * @return list<mixed>
     */
    public static function split(string $header, string $separators): array
    {
        $pattern = '/"[^"]*"(*SKIP)(*F)|' . preg_quote($separators[0], '/') . '/';

        if (($tokens = preg_split($pattern, $header)) === false) {
            throw new RuntimeException(sprintf('Header splitting failed with error: %s', preg_last_error_msg()));
        }

        return array_reduce($tokens, function (array $result, string $token) use ($separators) {
            $token = trim($token, ' "');
            $result[] = strlen($separators) === 1 ? $token : self::split($token, substr($separators, 1));
            return $result;
        }, []);
    }

    /**
     * Combine tokens into an associative array
     *
     * For example, the array `[['for', 1], ['proto', 122], ['moo']]` becomes the array `['for' => 1, 'proto' => 122, 'moo' => true]`
     *
     * @param list<mixed> $tokens
     *
     * @return array<string, mixed>
     */
    public static function combine(array $tokens): array
    {
        return array_reduce($tokens, function (array $result, $token) {
            if (count($token) === 0) {
                throw new UnexpectedValueException('Unexpected token format');
            }

            [$key, $value] = $token + [null, true];

            $result[$key] = $value;

            return $result;
        }, []);
    }

    /**
     * Parse a header string containing quality values
     *
     * @throws UnexpectedValueException If the header cannot be parsed due to a regex error
     *
     * @return array<float>
     */
    public static function parseQualityValues(string $header): array
    {
        $result = [];
        foreach (explode(',', $header) as $token) {
            if (($valueAndFactor = preg_split('/\s*;\s*q=/', trim($token))) === false) {
                throw new UnexpectedValueException('Cannot parse quality value and factor');
            }
            [$value, $factor] = $valueAndFactor + ['', 1.0];
            $result[$value] = round((float) $factor, 3);
        }
        arsort($result);
        return $result;
    }

    /**
     * Parse a header string containing ETags
     *
     * @throws UnexpectedValueException If the header cannot be parsed due to a regex error
     *
     * @return array<string>
     *
     * @since 2.4.0
     */
    public static function parseETags(string $header): array
    {
        if (preg_match_all('/(?:W\/)?"[^"]*"|[^\s,]+/', $header, $matches) === false) {
            throw new UnexpectedValueException('Cannot parse ETags');
        }
        return $matches[0];
    }

    /**
     * Fix a header name
     */
    public static function fixHeaderName(string $name): string
    {
        return str_replace('_', '-', ucwords(strtolower($name), '_-'));
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     *
     * Fix header names
     */
    public static function fixHeaderNames(array $headers): array
    {
        return Arr::mapKeys($headers, self::fixHeaderName(...));
    }
}
