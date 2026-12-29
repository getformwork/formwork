<?php

namespace Formwork\Tests\Unit\Authentication\Fixtures;

/**
 * Keeps the requested delays instead of waiting
 */
final class NativeFunctionsFixture
{
    /**
     * @var list<int>
     */
    private static array $delays = [];

    public static function usleep(int $microseconds): void
    {
        self::$delays[] = $microseconds;
    }

    /**
     * Return the delays in microseconds requested since the last call
     *
     * @return list<int>
     */
    public static function takeDelays(): array
    {
        $delays = self::$delays;
        self::$delays = [];
        return $delays;
    }
}
