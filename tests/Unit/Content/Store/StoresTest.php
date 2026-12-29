<?php

namespace Formwork\Tests\Unit\Content\Store;

use Formwork\Content\Store\AbstractStore;
use Formwork\Content\Store\JsonStore;
use Formwork\Content\Store\Reader;
use Formwork\Content\Store\YamlStore;
use Formwork\Tests\Clock;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(AbstractStore::class)]
#[CoversClass(Reader::class)]
#[CoversClass(JsonStore::class)]
#[CoversClass(YamlStore::class)]
#[UsesTempDirectory]
final class StoresTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = TESTS_TMP_PATH . '/nested/documents';
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testMissingDirectoriesHaveNoDocuments(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $this->assertSame([], $store->ids());
        $this->assertSame([], iterator_to_array($store->all()));
        $this->assertNull($store->find('first'));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testWrittenDocumentsCanBeRead(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $store->insert('second.document', ['title' => 'Second']);
        $store->insert('first', ['title' => 'First', 'tags' => ['a', 'b']]);

        $this->assertSame(['first', 'second.document'], $store->ids());
        $this->assertSame(['title' => 'First', 'tags' => ['a', 'b']], $store->find('first'));
        $this->assertSame(['first' => ['title' => 'First', 'tags' => ['a', 'b']], 'second.document' => ['title' => 'Second']], iterator_to_array($store->all()));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testDocumentsAreReplaced(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $store->insert('first', ['title' => 'First', 'text' => 'Text']);
        $store->update('first', ['title' => 'Changed']);

        $this->assertSame(['title' => 'Changed'], $store->find('first'));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testDocumentsAreReadAgainOnlyIfTheyHaveChanged(string $class, string $extension): void
    {
        $store = new $class($this->path);
        $store->insert('first', ['title' => 'First']);
        $file = "{$this->path}/first.{$extension}";
        Clock::advance(10);

        $this->assertSame(['title' => 'First'], $store->find('first'));
        $this->assertSame(['title' => 'First'], $store->find('first'));

        file_put_contents($file, str_replace('First', 'Changed', FileSystem::read($file)));
        Clock::stamp($file);

        $this->assertSame(['title' => 'Changed'], $store->find('first'));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testDocumentsAreInsertedOnlyIfMissingAndUpdatedOnlyIfExisting(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $this->captureException(InvalidArgumentException::class, fn() => $store->update('first', ['title' => 'Changed']));
        $this->assertSame([], $store->ids());

        $store->insert('first', ['title' => 'First']);

        $this->captureException(InvalidArgumentException::class, fn() => $store->insert('first', ['title' => 'Changed']));
        $this->assertSame(['title' => 'First'], $store->find('first'));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testDocumentsCanBeUpdatedOrInserted(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $store->updateOrInsert('first', ['title' => 'First', 'text' => 'Text']);
        $this->assertSame(['title' => 'First', 'text' => 'Text'], $store->find('first'));

        $store->updateOrInsert('first', ['title' => 'Changed']);
        $this->assertSame(['title' => 'Changed'], $store->find('first'));
        $this->assertSame(['first'], $store->ids());
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testDocumentsCanBeDeleted(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $store->insert('first', []);
        $store->insert('second', []);

        $store->delete('first');

        $this->assertSame(['second'], $store->ids());

        $this->expectException(InvalidArgumentException::class);
        $store->delete('first');
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testEmptyDocumentsHaveNoData(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $store->insert('first', []);
        FileSystem::write($this->path . "/second.{$extension}", $extension === 'json' ? '{}' : '');

        $this->assertSame(['first' => [], 'second' => []], iterator_to_array($store->all()));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testOtherFilesAreIgnored(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $store->insert('first', []);
        FileSystem::write($this->path . '/.gitkeep', '');
        FileSystem::write($this->path . '/notes.txt', 'Notes');

        $this->assertSame(['first'], $store->ids());
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testIdsAreCaseSensitiveOnEveryFileSystem(string $class, string $extension): void
    {
        $store = new $class($this->path);

        $store->insert('first', []);

        $this->assertNull($store->find('First'));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('invalidIdProvider')]
    public function testIdsNeverLeadOutsideTheDirectory(string $class, string $extension, string $id): void
    {
        $store = new $class($this->path);

        $store->insert('first', []);
        FileSystem::write(TESTS_TMP_PATH . "/nested/outside.{$extension}", 'Outside');

        $this->assertNull($store->find($id));

        $this->captureException(InvalidArgumentException::class, fn() => $store->insert($id, ['title' => 'Changed']));
        $this->captureException(InvalidArgumentException::class, fn() => $store->update($id, ['title' => 'Changed']));
        $this->captureException(InvalidArgumentException::class, fn() => $store->updateOrInsert($id, ['title' => 'Changed']));
        $this->captureException(InvalidArgumentException::class, fn() => $store->delete($id));

        $this->assertSame('Outside', FileSystem::read(TESTS_TMP_PATH . "/nested/outside.{$extension}"));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testDocumentsWithoutKeysAreReported(string $class, string $extension): void
    {
        FileSystem::createDirectory($this->path, recursive: true);
        FileSystem::write("{$this->path}/first.{$extension}", '[1, 2]');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains("first.{$extension}");

        new $class($this->path)->find('first');
    }

    public function testJsonDocumentsCanBeWrittenOnASingleLine(): void
    {
        new JsonStore($this->path)->insert('first', ['title' => 'First']);
        new JsonStore($this->path, prettyPrint: false)->insert('second', ['title' => 'Second']);

        $this->assertSame("{\n    \"title\": \"First\"\n}\n", FileSystem::read("{$this->path}/first.json"));
        $this->assertSame("{\"title\":\"Second\"}\n", FileSystem::read("{$this->path}/second.json"));
    }

    public function testInvalidJsonIsReportedWithTheNameOfTheFile(): void
    {
        FileSystem::createDirectory($this->path, recursive: true);
        FileSystem::write("{$this->path}/first.json", '{');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('first.json');

        new JsonStore($this->path)->find('first');
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testDocumentsChangedByOtherProgramsAreReadAgain(string $class, string $extension): void
    {
        $store = new $class($this->path);
        $store->insert('first', ['title' => 'First']);
        Clock::advance(1);

        $this->assertSame(['title' => 'First'], $store->find('first'));

        $content = str_replace('First', 'Changed', FileSystem::read("{$this->path}/first.{$extension}"));
        file_put_contents("{$this->path}/first.{$extension}", $content);
        file_put_contents("{$this->path}/second.{$extension}", $content);
        Clock::stamp("{$this->path}/first.{$extension}", "{$this->path}/second.{$extension}", $this->path);

        $this->assertSame(['first' => ['title' => 'Changed'], 'second' => ['title' => 'Changed']], iterator_to_array($store->all()));

        unlink("{$this->path}/first.{$extension}");
        $this->assertNull($store->find('first'));
    }

    /**
     * @param class-string<AbstractStore> $class
     */
    #[DataProvider('storeProvider')]
    public function testTheRevisionChangesWithTheDocuments(string $class, string $extension): void
    {
        $store = new $class($this->path);
        $revisions = [$store->revision()];

        $store->insert('first', ['title' => 'First']);
        // The file could change again in the same second, which may end while the test is running
        Clock::advance(-1);
        $this->assertNull($store->revision());

        Clock::advance(2);
        $revisions[] = $store->revision();
        $this->assertSame($revisions[1], $store->revision());

        $store->delete('first');
        Clock::stamp($this->path);
        $revisions[] = $store->revision();

        $this->assertNotContains(null, $revisions);
        $this->assertNotSame($revisions[0], $revisions[1]);
        $this->assertSame($revisions[0], $revisions[2]);
    }

    /**
     * @return iterable<string, array{class-string<AbstractStore>, string}>
     */
    public static function storeProvider(): iterable
    {
        yield 'YAML' => [YamlStore::class, 'yaml'];
        yield 'JSON' => [JsonStore::class, 'json'];
    }

    /**
     * @return iterable<string, array{class-string<AbstractStore>, string, string}>
     */
    public static function invalidIdProvider(): iterable
    {
        $ids = [
            'empty'            => '',
            'parent directory' => '../outside',
            'subdirectory'     => 'sub/first',
            'backslash'        => '..\outside',
            'absolute path'    => '/tmp/outside',
            'hidden file'      => '.first',
            'null byte'        => "first\0",
            'line break'       => "first\n",
        ];

        foreach (self::storeProvider() as $format => [$class, $extension]) {
            foreach ($ids as $name => $id) {
                yield "{$format}, {$name}" => [$class, $extension, $id];
            }
        }
    }
}
