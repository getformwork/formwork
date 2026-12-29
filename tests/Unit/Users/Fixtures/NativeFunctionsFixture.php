<?php

namespace Formwork\Tests\Unit\Users\Fixtures;

/**
 * Hashes passwords with the lowest cost, unless the test needs the default one, which takes much longer
 */
final class NativeFunctionsFixture
{
    private static bool $useDefaultCost = false;

    public static function useDefaultCost(bool $useDefaultCost = true): void
    {
        self::$useDefaultCost = $useDefaultCost;
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function password_hash(string $password, string $algo, array $options = []): string
    {
        return password_hash($password, $algo, self::$useDefaultCost ? $options : $options + ['cost' => 4]);
    }
}
