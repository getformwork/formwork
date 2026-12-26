<?php

namespace Formwork\Content;

/**
 * Holds the status of a file or a directory, to know whether it has changed since the last time it was read
 *
 * It must be read before the content: if this changes in the meantime, the status is already outdated
 *
 * @internal
 *
 * @since 3.0.0
 */
final readonly class FileStatus
{
    /**
     * @param string $value    String which changes when the file does
     * @param bool   $isStable Whether other changes would be detected, as times have a resolution of one second
     */
    private function __construct(
        public string $value,
        public bool $isStable,
    ) {}

    /**
     * Read the status of a file, or return `null` if it does not exist
     *
     * @phpstan-impure
     */
    public static function read(string $path): ?self
    {
        $now = time();
        $stat = @stat($path);

        if ($stat === false) {
            return null;
        }

        return new self(
            "{$stat['mtime']}:{$stat['ctime']}:{$stat['size']}:{$stat['ino']}",
            $stat['ctime'] < $now && $stat['mtime'] !== $now,
        );
    }
}
