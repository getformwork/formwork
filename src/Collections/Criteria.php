<?php

namespace Formwork\Collections;

use Closure;
use Formwork\Utils\Arr;
use InvalidArgumentException;

/**
 * Holds the conditions an item has to match
 *
 * As in SQL, `and` takes precedence over `or`: `where(a)->where(b)->orWhere(c)` means `(a and b) or c`.
 * Conditions can be grouped by passing a closure.
 *
 * @since 3.0.0
 *
 * @phpstan-type Condition array{string, string, mixed}|Criteria
 */
final class Criteria
{
    /**
     * Operators available in conditions
     */
    private const array OPERATORS = [
        '=',
        '!=',
        '<',
        '<=',
        '>',
        '>=',
        'in',
        'not in',
        'contains',
        'not contains',
        'starts with',
        'ends with',
        'exists',
    ];

    /**
     * Alternative groups of conditions
     *
     * @var list<list<Condition>>
     */
    private array $groups = [];

    /**
     * Add a condition which must be matched along with the previous ones
     *
     * @param Closure(self): mixed|string $field        Field name, also in dot notation, or closure used to group conditions
     * @param mixed                       ...$condition Operator and value, or only the value to compare with `=`
     */
    public function where(string|Closure $field, mixed ...$condition): self
    {
        $newCondition = $this->createCondition($field, array_values($condition));
        $this->groups[max(0, count($this->groups) - 1)][] = $newCondition;
        return $this;
    }

    /**
     * Add a condition which is an alternative to the previous ones
     *
     * @param Closure(self): mixed|string $field        Field name, also in dot notation, or closure used to group conditions
     * @param mixed                       ...$condition Operator and value, or only the value to compare with `=`
     */
    public function orWhere(string|Closure $field, mixed ...$condition): self
    {
        $this->groups[] = [$this->createCondition($field, array_values($condition))];
        return $this;
    }

    /**
     * Check if the given item matches the criteria
     *
     * @param array<string, mixed>          $item
     * @param Closure(string): mixed        $read    Function returning the value of a field, called only for the needed ones
     * @param Closure(string, mixed): mixed $convert Function converting the values of a field to the ones to compare
     */
    public function match(array $item, Closure $read, Closure $convert): bool
    {
        if ($this->groups === []) {
            return true;
        }

        $matches = fn(array|self $condition): bool => $condition instanceof self
            ? $condition->match($item, $read, $convert)
            : $this->matchCondition($item, $read, $convert, ...$condition);

        return array_any($this->groups, fn(array $conditions): bool => array_all($conditions, $matches));
    }

    /**
     * Get an array which identifies the criteria
     *
     * @return list<mixed>
     */
    public function toArray(): array
    {
        $describe = fn(array|self $condition): array => $condition instanceof self
            ? ['group' => $condition->toArray()]
            : $condition;

        return array_map(fn(array $conditions): array => array_map($describe, $conditions), $this->groups);
    }

    /**
     * Get the names of the fields used by the conditions
     *
     * @return list<string>
     */
    public function fields(): array
    {
        $fields = [];

        foreach (array_merge(...$this->groups) as $condition) {
            array_push($fields, ...($condition instanceof self ? $condition->fields() : [$condition[0]]));
        }

        return array_values(array_unique($fields));
    }

    /**
     * Create a condition from the arguments of `where()` or `orWhere()`
     *
     * @param Closure(self): mixed|string $field
     * @param list<mixed>                 $arguments Operator and value, or only the value
     *
     * @throws InvalidArgumentException If the arguments are not valid
     *
     * @return Condition
     */
    private function createCondition(string|Closure $field, array $arguments): array|self
    {
        if ($field instanceof Closure) {
            $criteria = new self();
            $field($criteria);
            return $criteria;
        }

        [$operator, $value] = match (count($arguments)) {
            0       => throw new InvalidArgumentException(sprintf('Missing value for the condition on field "%s"', $field)),
            1       => ['=', $arguments[0]],
            default => [$arguments[0], $arguments[1]],
        };

        // The operator of PHP is accepted as well
        if ($operator === '==') {
            $operator = '=';
        }

        if (!in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid operator "%s", expected one of "%s"',
                is_scalar($operator) ? $operator : get_debug_type($operator),
                implode('", "', self::OPERATORS),
            ));
        }

        if (in_array($operator, ['in', 'not in'], true) && !is_array($value)) {
            throw new InvalidArgumentException(sprintf('The value of the operator "%s" must be an array', $operator));
        }

        // Conditions identify the cached results, so other types cannot be used
        foreach (is_array($value) ? Arr::flatten($value) : [$value] as $item) {
            if ($item !== null && !is_scalar($item)) {
                throw new InvalidArgumentException(sprintf(
                    'Conditions accept only scalar values, arrays and null, %s given',
                    get_debug_type($item),
                ));
            }
        }

        return [$field, $operator, $value];
    }

    /**
     * Check if the given item matches a single condition
     *
     * @param array<string, mixed>          $item
     * @param Closure(string): mixed        $read
     * @param Closure(string, mixed): mixed $convert
     */
    private function matchCondition(array $item, Closure $read, Closure $convert, string $field, string $operator, mixed $expected): bool
    {
        if ($operator === 'exists') {
            return Arr::has($item, $field) === (bool) $expected;
        }

        $value = $convert($field, $read($field));

        if ($operator === 'in' || $operator === 'not in') {
            $values = array_map(static fn(mixed $item): mixed => $convert($field, $item), (array) $expected);
            return $this->isIn($value, $values) === ($operator === 'in');
        }

        if ($operator === 'starts with' || $operator === 'ends with') {
            return is_string($value) && is_scalar($expected) && ($operator === 'starts with'
                ? str_starts_with($value, (string) $expected)
                : str_ends_with($value, (string) $expected));
        }

        if ($operator === 'contains' || $operator === 'not contains') {
            // Lists contain items, so the expected one is converted as a list too
            $expected = is_array($value) ? ((array) $convert($field, [$expected]))[0] ?? null : $expected;
            return $this->contains($value, $expected) === ($operator === 'contains');
        }

        $expected = $convert($field, $expected);

        return match ($operator) {
            '='     => $this->isEqual($value, $expected),
            '!='    => !$this->isEqual($value, $expected),
            '<'     => ($result = $this->compare($value, $expected)) !== null && $result < 0,
            '<='    => ($result = $this->compare($value, $expected)) !== null && $result <= 0,
            '>'     => ($result = $this->compare($value, $expected)) !== null && $result > 0,
            '>='    => ($result = $this->compare($value, $expected)) !== null && $result >= 0,
            default => false,
        };
    }

    /**
     * Check if two values are equal, without the implicit conversions of PHP
     */
    private function isEqual(mixed $value, mixed $expected): bool
    {
        // Integers and floats are different types only for PHP
        return $value === $expected || ($this->isNumber($value) && $this->isNumber($expected) && $value == $expected);
    }

    /**
     * Check if a value is equal to any of the given ones
     *
     * @param array<mixed> $values
     */
    private function isIn(mixed $value, array $values): bool
    {
        return array_any($values, fn(mixed $item): bool => $this->isEqual($value, $item));
    }

    /**
     * Check if an array contains a value, or a string another one
     */
    private function contains(mixed $value, mixed $expected): bool
    {
        return match (true) {
            is_array($value)  => $this->isIn($expected, $value),
            is_string($value) => is_string($expected) && str_contains($value, $expected),
            default           => false,
        };
    }

    /**
     * Compare numbers with numbers and strings with strings, without the implicit conversions of PHP
     *
     * @return int|null `null` if the values cannot be compared
     */
    private function compare(mixed $value, mixed $expected): ?int
    {
        return match (true) {
            $this->isNumber($value) && $this->isNumber($expected) => $value <=> $expected,
            is_string($value) && is_string($expected)             => strcmp($value, $expected),
            default                                               => null,
        };
    }

    /**
     * Check if a value is an integer or a float, but not a numeric string
     */
    private function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }
}
