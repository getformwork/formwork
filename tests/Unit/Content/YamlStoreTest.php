<?php

namespace Formwork\Tests\Unit\Content;

use Formwork\Content\YamlStore;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(YamlStore::class)]
#[UsesTempDirectory]
final class YamlStoreTest extends TestCase
{
    private string $path;

    private YamlStore $yamlStore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = TESTS_TMP_PATH . '/nested/documents';
        $this->yamlStore = new YamlStore($this->path);
    }

    public function testMissingFoldersHaveNoDocuments(): void
    {
        $this->assertSame([], $this->yamlStore->ids());
        $this->assertSame([], iterator_to_array($this->yamlStore->all()));
        $this->assertNull($this->yamlStore->find('first'));
    }

    public function testWrittenDocumentsCanBeRead(): void
    {
        $this->yamlStore->write('second.document', ['title' => 'Second']);
        $this->yamlStore->write('first', ['title' => 'First', 'tags' => ['a', 'b']]);

        $this->assertSame(['first', 'second.document'], $this->yamlStore->ids());
        $this->assertSame(['title' => 'First', 'tags' => ['a', 'b']], $this->yamlStore->find('first'));
        $this->assertSame(['first' => ['title' => 'First', 'tags' => ['a', 'b']], 'second.document' => ['title' => 'Second']], iterator_to_array($this->yamlStore->all()));
    }

    public function testDocumentsAreReplaced(): void
    {
        $this->yamlStore->write('first', ['title' => 'First', 'text' => 'Text']);
        $this->yamlStore->write('first', ['title' => 'Changed']);

        $this->assertSame(['title' => 'Changed'], $this->yamlStore->find('first'));
    }

    public function testDocumentsCanBeDeleted(): void
    {
        $this->yamlStore->write('first', []);
        $this->yamlStore->write('second', []);

        $this->yamlStore->delete('first');

        $this->assertSame(['second'], $this->yamlStore->ids());

        $this->expectException(InvalidArgumentException::class);
        $this->yamlStore->delete('first');
    }

    public function testEmptyDocumentsHaveNoData(): void
    {
        $this->yamlStore->write('first', []);
        FileSystem::write($this->path . '/second.yaml', '');

        $this->assertSame(['first' => [], 'second' => []], iterator_to_array($this->yamlStore->all()));
    }

    public function testOtherFilesAreIgnored(): void
    {
        $this->yamlStore->write('first', []);
        FileSystem::write($this->path . '/.gitkeep', '');
        FileSystem::write($this->path . '/notes.txt', 'Notes');

        $this->assertSame(['first'], $this->yamlStore->ids());
    }

    public function testIdsAreCaseSensitiveOnEveryFileSystem(): void
    {
        $this->yamlStore->write('first', []);

        $this->assertNull($this->yamlStore->find('First'));
    }

    #[DataProvider('invalidIdProvider')]
    public function testIdsNeverLeadOutsideTheFolder(string $id): void
    {
        $this->yamlStore->write('first', []);
        FileSystem::write(TESTS_TMP_PATH . '/nested/outside.yaml', 'title: Outside');

        $this->assertNull($this->yamlStore->find($id));

        $this->captureException(InvalidArgumentException::class, fn() => $this->yamlStore->write($id, ['title' => 'Changed']));
        $this->captureException(InvalidArgumentException::class, fn() => $this->yamlStore->delete($id));

        $this->assertSame('title: Outside', FileSystem::read(TESTS_TMP_PATH . '/nested/outside.yaml'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIdProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'parent directory' => ['../outside'];
        yield 'subdirectory' => ['sub/first'];
        yield 'backslash' => ['..\outside'];
        yield 'absolute path' => ['/tmp/outside'];
        yield 'hidden file' => ['.first'];
        yield 'null byte' => ["first\0"];
        yield 'line break' => ["first\n"];
    }
}
