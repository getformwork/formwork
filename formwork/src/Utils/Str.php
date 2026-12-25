<?php

namespace Formwork\Utils;

use Closure;
use Formwork\Traits\StaticClass;
use RuntimeException;
use UnexpectedValueException;

final class Str
{
    use StaticClass;

    /**
     * Whitespace characters of slugs, the same matched by `\s` in JavaScript regular expressions
     */
    private const string SLUG_WHITESPACE_REGEX = '/[\t\n\x{000B}\f\r \x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+/u';

    /**
     * Translate map to make slugs
     *
     * @var array<string, string>
     */
    private const array SLUG_TRANSLATE_MAP = [
        '"'  => '-',
        '\'' => '-',
        '/'  => '-',
        '\\' => '-',
        '_'  => '-',
        '~'  => '-',
        '¢'  => 'c',
        'ß'  => 'ss',
        'à'  => 'a',
        'á'  => 'a',
        'â'  => 'a',
        'ã'  => 'a',
        'ä'  => 'ae',
        'å'  => 'a',
        'æ'  => 'ae',
        'ç'  => 'c',
        'è'  => 'e',
        'é'  => 'e',
        'ê'  => 'e',
        'ë'  => 'e',
        'ì'  => 'i',
        'í'  => 'i',
        'î'  => 'i',
        'ï'  => 'i',
        'ð'  => 'd',
        'ñ'  => 'n',
        'ò'  => 'o',
        'ó'  => 'o',
        'ô'  => 'o',
        'õ'  => 'o',
        'ö'  => 'oe',
        'ø'  => 'o',
        'ù'  => 'u',
        'ú'  => 'u',
        'û'  => 'u',
        'ü'  => 'ue',
        'ý'  => 'y',
        'þ'  => 'th',
        'ÿ'  => 'y',
        'ā'  => 'a',
        'ă'  => 'a',
        'ą'  => 'a',
        'ć'  => 'c',
        'ĉ'  => 'c',
        'ċ'  => 'c',
        'č'  => 'c',
        'ď'  => 'd',
        'đ'  => 'd',
        'ē'  => 'e',
        'ĕ'  => 'e',
        'ė'  => 'e',
        'ę'  => 'e',
        'ě'  => 'e',
        'ĝ'  => 'g',
        'ğ'  => 'g',
        'ġ'  => 'g',
        'ģ'  => 'g',
        'ĥ'  => 'h',
        'ħ'  => 'h',
        'ĩ'  => 'i',
        'ī'  => 'i',
        'ĭ'  => 'i',
        'į'  => 'i',
        'ı'  => 'i',
        'ĳ'  => 'ij',
        'ĵ'  => 'j',
        'ķ'  => 'k',
        'ĸ'  => 'k',
        'ĺ'  => 'l',
        'ļ'  => 'l',
        'ľ'  => 'l',
        'ŀ'  => 'l',
        'ł'  => 'l',
        'ń'  => 'n',
        'ņ'  => 'n',
        'ň'  => 'n',
        'ŉ'  => 'n',
        'ŋ'  => 'n',
        'ō'  => 'o',
        'ŏ'  => 'o',
        'ő'  => 'o',
        'œ'  => 'oe',
        'ŕ'  => 'r',
        'ŗ'  => 'r',
        'ř'  => 'r',
        'ś'  => 's',
        'ŝ'  => 's',
        'ş'  => 's',
        'š'  => 's',
        'ţ'  => 't',
        'ť'  => 't',
        'ŧ'  => 't',
        'ũ'  => 'u',
        'ū'  => 'u',
        'ŭ'  => 'u',
        'ů'  => 'u',
        'ű'  => 'u',
        'ų'  => 'u',
        'ŵ'  => 'w',
        'ŷ'  => 'y',
        'ź'  => 'z',
        'ż'  => 'z',
        'ž'  => 'z',
        'ș'  => 's',
        'ț'  => 't',
        'ſ'  => 's',
        '–'  => '-',
        '—'  => '-',
        '‘'  => '-',
        '’'  => '-',
        '“'  => '-',
        '”'  => '-',
    ];

    /**
     * Regex to match interpolated sequences in strings
     */
    private const string INTERPOLATION_REGEX = '/(\\\)?{{([\-._a-z]+)\\\?}}/i';

    /**
     * Return whether $haystack string starts with $needle
     *
     * @deprecated since 2.4.0 Use built-in `str_starts_with()` instead
     */
    public static function startsWith(string $haystack, string $needle): bool
    {
        trigger_error(sprintf('%s() is deprecated since 2.4.0. Use built-in str_starts_with() instead.', __METHOD__), E_USER_DEPRECATED);
        return str_starts_with($haystack, $needle);
    }

    /**
     * Return whether $haystack string ends with $needle
     *
     * @deprecated since 2.4.0 Use built-in `str_ends_with()` instead
     */
    public static function endsWith(string $haystack, string $needle): bool
    {
        trigger_error(sprintf('%s() is deprecated since 2.4.0. Use built-in str_ends_with() instead.', __METHOD__), E_USER_DEPRECATED);
        return str_ends_with($haystack, $needle);
    }

    /**
     * Return whether $haystack string contains $needle (the empty string is always contained)
     *
     * @deprecated since 2.4.0 Use built-in `str_contains()` instead
     */
    public static function contains(string $haystack, string $needle): bool
    {
        trigger_error(sprintf('%s() is deprecated since 2.4.0. Use built-in str_contains() instead.', __METHOD__), E_USER_DEPRECATED);
        return str_contains($haystack, $needle);
    }

    /**
     * Return the portion of $haystack before the first occurrence of $needle
     */
    public static function before(string $haystack, string $needle): string
    {
        if ($needle === '') {
            return $haystack;
        }
        $position = strpos($haystack, $needle);
        return $position !== false ? substr($haystack, 0, $position) : $haystack;
    }

    /**
     * Return the portion of $haystack before the last occurrence $needle
     */
    public static function beforeLast(string $haystack, string $needle): string
    {
        if ($needle === '') {
            return $haystack;
        }
        $position = strrpos($haystack, $needle);
        return $position !== false ? substr($haystack, 0, $position) : $haystack;
    }

    /**
     * Return the portion of $haystack after the first occurrence of $needle
     */
    public static function after(string $haystack, string $needle): string
    {
        if ($needle === '') {
            return $haystack;
        }
        $position = strpos($haystack, $needle);
        return $position !== false ? substr($haystack, $position + strlen($needle)) : $haystack;
    }

    /**
     * Return the portion of $haystack after the last occurrence of $needle
     */
    public static function afterLast(string $haystack, string $needle): string
    {
        if ($needle === '') {
            return $haystack;
        }
        $position = strrpos($haystack, $needle);
        return $position !== false ? substr($haystack, $position + strlen($needle)) : $haystack;
    }

    /**
     * Escape HTML tags, quotes and ampersands from a given string
     */
    public static function escape(string $string): string
    {
        return htmlspecialchars($string, ENT_QUOTES | ENT_SUBSTITUTE, 'utf-8', false);
    }

    /**
     * Escape quotes and ampersands from a given string (to be used with HTML attributes)
     */
    public static function escapeAttr(string $string): string
    {
        return str_replace(['&lt;', '&gt;'], ['<', '>'], self::escape($string));
    }

    /**
     * Remove HTML tags and decode HTML entities from a given string
     *
     * The result is plain text: since entities are decoded, it can contain characters like `<` and `&`
     * and must be escaped when printed in HTML
     */
    public static function removeHTML(string $string): string
    {
        return html_entity_decode(strip_tags($string), ENT_QUOTES | ENT_HTML5, 'utf-8');
    }

    /**
     * Make slug from a given string
     */
    public static function slug(string $string): string
    {
        if (!extension_loaded('mbstring')) {
            throw new RuntimeException(sprintf('%s() requires the extension "mbstring" to be enabled', __METHOD__));
        }

        // Whitespace becomes hyphens, and hyphens at the ends are removed after the characters not allowed, which can be at the ends instead of them
        return preg_replace([self::SLUG_WHITESPACE_REGEX, '/[^a-z0-9-]/', '/-+/', '/^-|-$/'], ['-', '', '-', ''], strtr(mb_strtolower($string), self::SLUG_TRANSLATE_MAP))
            ?? throw new RuntimeException(sprintf('Replacement failed with error: %s', preg_last_error_msg()));
    }

    /**
     * Append a suffix to a given string if missing
     */
    public static function append(string $string, string $suffix): string
    {
        return str_ends_with($string, $suffix) ? $string : $string . $suffix;
    }

    /**
     * Prepend a prefix to a given string if missing
     */
    public static function prepend(string $string, string $prefix): string
    {
        return str_starts_with($string, $prefix) ? $string : $prefix . $string;
    }

    /**
     * Wrap a string with another
     */
    public static function wrap(string $string, string $wrap): string
    {
        return self::append(self::prepend($string, $wrap), $wrap);
    }

    /**
     * Remove $needle from $haystack if it is at the beginning, otherwise return $haystack
     */
    public static function removeStart(string $haystack, string $needle): string
    {
        return str_starts_with($haystack, $needle) ? substr($haystack, strlen($needle)) : $haystack;
    }

    /**
     * Remove $needle from $haystack if it is at the end, otherwise return $haystack
     */
    public static function removeEnd(string $haystack, string $needle): string
    {
        return str_ends_with($haystack, $needle) ? substr($haystack, 0, -strlen($needle)) : $haystack;
    }

    /**
     * Convert dot notation to brackets notation
     */
    public static function dotNotationToBrackets(string $string): string
    {
        $segments = explode('.', $string);
        return array_shift($segments) . implode('', Arr::map($segments, fn($segment) => '[' . $segment . ']'));
    }

    /**
     * Interpolate values between `{{` and `}}` in a string using an array or a callback
     *
     * @param string                       $string The string containing interpolation sequences
     * @param array<string, mixed>|Closure $data   Array of key-value pairs or callback function for interpolation
     */
    public static function interpolate(string $string, array|Closure $data): string
    {
        return preg_replace_callback(
            self::INTERPOLATION_REGEX,
            static function (array $matches) use ($data): string {
                [, $escape, $key] = $matches;

                if (is_string($escape)) {
                    return '{{' . $key . '}}';
                }

                if (is_array($data)) {
                    return $data[$key] ?? '{{' . $key . '}}';
                }

                return $data($key);
            },
            $string,
            flags: PREG_UNMATCHED_AS_NULL,
        ) ?? throw new RuntimeException(sprintf('Interpolation sequences matching failed with error: %s', preg_last_error_msg()));
    }

    /**
     * Split a string in chunks of given length with a delimiter
     *
     * @param int    $length    The length of each chunk
     * @param string $delimiter The delimiter to use between chunks
     *
     * @throws UnexpectedValueException If the length parameter is not greater than 0
     */
    public static function chunk(string $string, int $length, string $delimiter): string
    {
        if ($length <= 0) {
            throw new UnexpectedValueException('$length must be greater than 0');
        }
        return implode($delimiter, str_split($string, $length));
    }

    /**
     * Convert a string to dash-case
     *
     * @since 2.3.0
     */
    public static function toDashCase(string $string): string
    {
        if (($parts = preg_split('/(?=[A-Z](?:[a-z]))/', $string)) === false) {
            throw new RuntimeException(sprintf('String split failed with error: %s', preg_last_error_msg()));
        }
        return strtolower(implode('-', array_filter($parts)));
    }

    /**
     * Convert a string to snake_case
     *
     * @since 2.3.0
     */
    public static function toSnakeCase(string $string): string
    {
        if (($parts = preg_split('/(?=[A-Z](?:[a-z]))/', $string)) === false) {
            throw new RuntimeException(sprintf('String split failed with error: %s', preg_last_error_msg()));
        }
        return strtolower(implode('_', array_filter($parts)));
    }

    /**
     * Convert a string to camelCase
     *
     * @since 2.3.0
     */
    public static function toCamelCase(string $string): string
    {
        return lcfirst(str_replace(['-', '_'], '', ucwords($string, '-_')));
    }
}
