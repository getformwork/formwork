<?php

namespace Formwork\Utils;

use Error;
use Formwork\Traits\StaticClass;
use InvalidArgumentException;

final class Constraint
{
    use StaticClass;

    /**
     * Values considered true when parsed as boolean
     *
     * @var list<mixed>
     */
    public const array TRUTHY_VALUES = [true, 1, 'true', '1', 'on', 'yes'];

    /**
     * Values considered false when parsed as boolean
     *
     * @var list<mixed>
     */
    public const array FALSY_VALUES = [false, 0, 'false', '0', 'off', 'no'];

    /**
     * Values considered null when parsed as such
     *
     * @var list<mixed>
     */
    public const array EMPTY_VALUES = [null, '', []];

    /**
     * Return whether a value is considered true when parsed as boolean
     */
    public static function isTruthy(mixed $value): bool
    {
        return in_array($value, self::TRUTHY_VALUES, true);
    }

    /**
     * Return whether a value is considered false when parsed as boolean
     */
    public static function isFalsy(mixed $value): bool
    {
        return in_array($value, self::FALSY_VALUES, true);
    }

    /**
     * Return whether a value is considered empty
     */
    public static function isEmpty(mixed $value): bool
    {
        return in_array($value, self::EMPTY_VALUES, true);
    }

    /**
     * Return whether a value is equal to another
     */
    public static function isEqualTo(mixed $value, mixed $comparison, bool $strict = true): bool
    {
        return $strict ? $value === $comparison : $value == $comparison;
    }

    /**
     * Return whether a value is not equal to another
     */
    public static function isNotEqualTo(mixed $value, mixed $comparison, bool $strict = true): bool
    {
        return $strict ? $value !== $comparison : $value != $comparison;
    }

    /**
     * Return whether a value is greater than another
     */
    public static function isGreaterThan(int|float $value, int|float $comparison): bool
    {
        return $value > $comparison;
    }

    /**
     * Return whether a value is greater than or equal to another
     */
    public static function isGreaterThanOrEqualTo(int|float $value, int|float $comparison): bool
    {
        return $value >= $comparison;
    }

    /**
     * Return whether a value is less than another
     */
    public static function isLessThan(int|float $value, int|float $comparison): bool
    {
        return $value < $comparison;
    }

    /**
     * Return whether a value is less than or equal to another
     */
    public static function isLessThanOrEqualTo(int|float $value, int|float $comparison): bool
    {
        return $value <= $comparison;
    }

    /**
     * Return whether a value matches the specified regex pattern
     *
     * Regexes enclosed in slashes, like `/^[a-z]+$/`, are accepted too
     *
     * @param bool $entireMatch Whether to match the entire string or allow partial matches
     *
     * @throws InvalidArgumentException If the regex is invalid
     */
    public static function matchesRegex(string $value, string $regex, bool $entireMatch = true): bool
    {
        $pattern = strlen($regex) > 1 && str_starts_with($regex, '/') && str_ends_with($regex, '/')
            ? substr($regex, 1, -1)
            : $regex;

        // `\z` is used instead of `$`, which also matches before a final newline
        $pattern = $entireMatch ? "^(?:{$pattern})\\z" : $pattern;

        // The regex is delimited by a control character, which is escaped if present, so that no character of the regex conflicts with the delimiters
        $pattern = "\x01" . str_replace("\x01", '\x01', $pattern) . "\x01u";

        // Compilation errors are reported only as warnings, so previous errors are cleared to tell them apart
        error_clear_last();

        $result = @preg_match($pattern, $value);

        if ($result === false) {
            // Values that are not valid UTF-8 cannot match
            if (preg_last_error() === PREG_BAD_UTF8_ERROR) {
                return false;
            }

            throw new InvalidArgumentException(sprintf('Invalid regex "%s": %s', $regex, error_get_last()['message'] ?? preg_last_error_msg()));
        }

        return (bool) $result;
    }

    /**
     * Return whether a value is in the specified range
     *
     * @param float|int $start      The minimum value of the range
     * @param float|int $end        The maximum value of the range
     * @param bool      $includeMin Whether to include the minimum value in the range
     * @param bool      $includeMax Whether to include the maximum value in the range
     */
    public static function isInRange(
        int|float $value,
        int|float $start = -PHP_FLOAT_MAX,
        int|float $end = PHP_FLOAT_MAX,
        bool $includeMin = true,
        bool $includeMax = true,
    ): bool {
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }
        return ($includeMin ? $value >= $start : $value > $start)
            && ($includeMax ? $value <= $end : $value < $end);
    }

    /**
     * Return whether an integer value is in the specified range
     *
     * @param int  $start      The minimum value of the range
     * @param int  $end        The maximum value of the range
     * @param int  $step       The step interval for valid values within the range
     * @param bool $includeMin Whether to include the minimum value in the range
     * @param bool $includeMax Whether to include the maximum value in the range
     */
    public static function isInIntegerRange(
        int $value,
        int $start = PHP_INT_MIN,
        int $end = PHP_INT_MAX,
        int $step = 1,
        bool $includeMin = true,
        bool $includeMax = true,
    ): bool {
        return self::isInRange($value, $start, $end, $includeMin, $includeMax)
            && ((($value % $step) - (min($start, $end) % $step)) % $step === 0);
    }

    /**
     * Return whether a value is of the specified type
     *
     * @param string $type       The type name or class name to check against
     * @param bool   $unionTypes Whether to support union types separated by `|`
     *
     * @throws Error If the type parameter contains an invalid class name when checking instanceof
     */
    public static function isOfType(mixed $value, string $type, bool $unionTypes = false): bool
    {
        if ($unionTypes) {
            return Arr::some(explode('|', $type), fn($type) => self::isOfType($value, $type, unionTypes: false));
        }
        if (is_object($value)) {
            return $value instanceof $type;
        }
        return get_debug_type($value) === $type;
    }

    /**
     * Return whether an array value has the specified keys
     *
     * @param array<string, mixed> $value
     * @param array<string>        $keys
     */
    public static function hasKeys(array $value, array $keys): bool
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $value)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Return whether a value is an URI
     *
     * @since 2.4.0
     */
    public static function isUri(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Return whether a value is an email address
     *
     * @since 2.4.0
     */
    public static function isEmail(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Return whether a value is an IP address
     *
     * @since 2.4.0
     */
    public static function isIp(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Return whether a value is an IPv4 address
     *
     * @since 2.4.0
     */
    public static function isIpv4(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    /**
     * Return whether a value is an IPv6 address
     *
     * @since 2.4.0
     */
    public static function isIpv6(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    /**
     * Return whether a value is a valid hostname
     *
     * @since 2.4.0
     */
    public static function isHostname(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }
}
