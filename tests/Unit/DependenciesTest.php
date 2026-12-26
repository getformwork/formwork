<?php

namespace Formwork\Tests\Unit;

use Formwork\Tests\TestCase;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * General purpose code must not know about pages, the site or the application
 */
#[CoversNothing]
final class DependenciesTest extends TestCase
{
    /**
     * Namespaces which can only use each other
     *
     * @var list<string>
     */
    private const array BASE_NAMESPACES = [
        'Cache',
        'Collections',
        'Config',
        'Data',
        'Debug',
        'Events',
        'Http',
        'Images',
        'Interpolator',
        'Log',
        'Parsers',
        'Router',
        'Sanitizer',
        'Services',
        'Translations',
        'Utils',
        'View',
    ];

    /**
     * Dependencies still to be removed, never add new ones
     *
     * @var list<string>
     */
    private const array KNOWN_VIOLATIONS = [
        'Http\Client uses App',
        'Images\Image uses Files\File',
        'Parsers\Extensions\CommonMark\FormworkExtension uses Site',
        'Parsers\Extensions\CommonMark\LinkBaseProcessor uses Site',
        'Services\ServiceProviderInterface uses App',
        'View\ViewFactory uses App',
    ];

    public function testBaseCodeDoesNotDependOnTheRestOfFormwork(): void
    {
        $sourcePath = dirname(__DIR__, 2) . '/src';
        $violations = [];

        foreach (self::BASE_NAMESPACES as $namespace) {
            foreach (FileSystem::listRecursive("{$sourcePath}/{$namespace}", FileSystem::LIST_FILES) as $file) {
                // Service providers connect the services to the application
                if (FileSystem::extension($file) !== 'php' || str_ends_with($file, 'ServiceProvider.php')) {
                    continue;
                }

                preg_match_all('/^use Formwork\\\([\w\\\]+)/m', FileSystem::read("{$sourcePath}/{$namespace}/{$file}"), $matches);

                foreach ($matches[1] as $class) {
                    if (!in_array(explode('\\', $class)[0], self::BASE_NAMESPACES, true)) {
                        $violations[] = $namespace . '\\' . str_replace('/', '\\', substr($file, 0, -4)) . ' uses ' . $class;
                    }
                }
            }
        }

        sort($violations);

        $this->assertSame(self::KNOWN_VIOLATIONS, $violations);
    }

    /**
     * The panel is optional, so nothing of Formwork can require it
     */
    public function testFormworkDoesNotKnowThePanel(): void
    {
        $root = dirname(__DIR__, 2);
        $references = [];

        foreach (['config', 'fields', 'schemes', 'src', 'translations', 'views'] as $directory) {
            foreach (FileSystem::listRecursive("{$root}/{$directory}", FileSystem::LIST_FILES) as $file) {
                // The panel is still in this repository, and it is configured with the rest
                if (str_starts_with("{$directory}/{$file}", 'src/Panel/') || in_array("{$directory}/{$file}", ['config/system.yaml', 'src/App.php'], true)) {
                    continue;
                }

                if (preg_match('/Formwork\\\Panel|@panel|->panel\(|[\'"{.]panel\.[a-z]/i', FileSystem::read("{$root}/{$directory}/{$file}"), $matches) === 1) {
                    $references["{$directory}/{$file}"] = $matches[0];
                }
            }
        }

        $this->assertSame([], $references);
    }
}
