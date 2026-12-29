<?php

namespace Formwork\Tests;

use Formwork\Utils\FileSystem;

/**
 * Gives the time to the classes of the contents and of the pages, so that tests can move it forward instead of waiting
 */
final class Clock
{
    private static int $offset = 0;

    /**
     * Get the current time, moved forward by the test
     */
    public static function time(): int
    {
        return time() + self::$offset;
    }

    /**
     * Move the time forward
     */
    public static function advance(int $seconds): void
    {
        self::$offset += $seconds;
    }

    /**
     * Go back to the time of the system
     */
    public static function reset(): void
    {
        self::$offset = 0;
    }

    /**
     * Set the time of files and directories just changed, as the system does not know that it was moved forward
     */
    public static function stamp(string ...$paths): void
    {
        foreach ($paths as $path) {
            FileSystem::assertExists($path);
            touch($path, self::time());
        }
    }
}
