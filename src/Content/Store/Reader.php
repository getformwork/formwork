<?php

namespace Formwork\Content\Store;

use Closure;
use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Parsers\Exceptions\ParseException;

/**
 * Reads files and directories, only once until they change
 *
 * @internal
 *
 * @since 3.0.0
 */
final class Reader
{
    /**
     * Results already obtained by path, and the revisions of the files when they were read
     *
     * @var array<string, array{revision: string, result: mixed}>
     */
    private array $results = [];

    /**
     * Get the result of reading a file or a directory, or return `null` if it does not exist
     *
     * @template T
     *
     * @param Closure(string): T $read Function reading the given path, always the same for each path
     *
     * @throws InvalidContentException If the content of the file is not valid
     *
     * @return T|null
     *
     * @phpstan-impure
     */
    public function read(string $path, Closure $read): mixed
    {
        // The revision must be obtained before reading the file
        ['revision' => $revision, 'stable' => $stable] = $this->stat($path);

        if ($revision !== null && ($this->results[$path]['revision'] ?? null) === $revision) {
            return $this->results[$path]['result'];
        }

        unset($this->results[$path]);

        if ($revision === null) {
            return null;
        }

        try {
            $result = $read($path);
        } catch (ParseException $e) {
            throw new InvalidContentException($e->getMessage(), $path, $e);
        }

        if ($stable) {
            $this->results[$path] = ['revision' => $revision, 'result' => $result];
        }

        return $result;
    }

    /**
     * Get a string which changes every time the given files do, or `null` if the changes cannot be detected at the moment
     *
     * @param iterable<string> $paths
     *
     * @phpstan-impure
     */
    public function revision(iterable $paths): ?string
    {
        $revisions = '';

        foreach ($paths as $path) {
            ['revision' => $revision, 'stable' => $stable] = $this->stat($path);

            if (!$stable) {
                return null;
            }

            $revisions .= "{$path}:{$revision}\n";
        }

        return hash('sha256', $revisions);
    }

    /**
     * Get the revision of a file, `null` if it does not exist, and whether other changes would be detected, as times have a resolution of one second
     *
     * @return array{revision: string|null, stable: bool}
     *
     * @phpstan-impure
     */
    private function stat(string $path): array
    {
        $now = time();
        $stat = @stat($path);

        if ($stat === false) {
            return ['revision' => null, 'stable' => false];
        }

        return [
            'revision' => "{$stat['mtime']}:{$stat['ctime']}:{$stat['size']}:{$stat['ino']}",
            'stable'   => $stat['ctime'] < $now && $stat['mtime'] !== $now,
        ];
    }
}
