<?php

namespace Formwork\Tests\Unit\Translations;

use Formwork\Parsers\Yaml;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks that the translation strings referenced by the code are defined. Used by the tests of the plugins too
 *
 * @mixin TestCase
 */
trait ChecksTranslationKeys
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function referencedKeysProvider(): iterable
    {
        $keys = [];

        foreach (self::sourcePaths() as $path) {
            $files = FileSystem::isDirectory($path, assertExists: false)
                ? array_map(static fn(string $file): string => FileSystem::joinPaths($path, $file), iterator_to_array(FileSystem::listRecursive($path), false))
                : [$path];

            foreach ($files as $file) {
                if (FileSystem::extension($file) !== 'php') {
                    continue;
                }

                $contents = FileSystem::read($file);

                preg_match_all('/->translate\(\s*[\'"]([A-Za-z0-9_.]+)[\'"]/', $contents, $matches);

                // Language strings of translated exceptions, which pass them to the constructor after the message
                $exceptionMatches = [1 => []];
                if (str_ends_with($file, 'Exception.php')) {
                    preg_match_all('/parent::__construct\([^;]*?,\s*\'([a-z][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)+)\'\s*[,)]/s', $contents, $exceptionMatches);
                }

                foreach ([...$matches[1], ...$exceptionMatches[1]] as $key) {
                    // Keys ending with a dot are completed at runtime
                    if (!str_ends_with($key, '.')) {
                        $keys[$key] = [$key];
                    }
                }
            }
        }

        return $keys;
    }

    #[DataProvider('referencedKeysProvider')]
    public function testReferencedKeysAreDefined(string $key): void
    {
        $this->assertArrayHasKey($key, $this->definedKeys());
    }

    /**
     * Files and folders containing code that references translation strings
     *
     * @return list<string>
     */
    abstract protected static function sourcePaths(): array;

    /**
     * Files of the English translation strings, which are the reference for every other language
     *
     * @return list<string>
     */
    abstract protected static function translationFiles(): array;

    /**
     * @return array<string, mixed>
     */
    private function definedKeys(): array
    {
        static $keys;

        return $keys ??= array_merge(...array_map(Yaml::parseFile(...), self::translationFiles()));
    }
}
