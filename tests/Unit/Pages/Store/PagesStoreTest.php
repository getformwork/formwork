<?php

namespace Formwork\Tests\Unit\Pages\Store;

use Formwork\App;
use Formwork\Pages\Pages;
use Formwork\Pages\Store\ContentFile;
use Formwork\Pages\Store\PagesStore;
use Formwork\Tests\Clock;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\BuildsPages;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(PagesStore::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PagesStoreTest extends TestCase
{
    use BuildsPages;

    private const string PAGE = "---\ntitle: T\n---\n";

    public function testPathsAreListedInOrder(): void
    {
        $store = $this->storeOf($this->pagesFromFiles([
            '10-c/default.md'     => self::PAGE,
            '2-b/default.md'      => self::PAGE,
            '2-b/d/default.md'    => self::PAGE,
            'folder/e/default.md' => self::PAGE,
            '_draft/default.md'   => self::PAGE,
            '.hidden/default.md'  => self::PAGE,
            'images/image.svg'    => '<svg/>',
        ]));

        $this->assertSame(['/2-b/', '/2-b/d/', '/10-c/', '/folder/e/'], $store->list());
        $this->assertSame(['/2-b/', '/10-c/'], $store->list(recursive: false));
        $this->assertSame(['/2-b/d/'], $store->list('/2-b/'));
        $this->assertSame([], $store->list('/missing/'));
    }

    public function testPathsAreFoundByRoute(): void
    {
        $store = $this->storeOf($this->pagesFromFiles(['1-a/2-b/default.md' => self::PAGE, '_c/default.md' => self::PAGE]));

        $this->assertSame('/1-a/2-b/', $store->routeToPath('/a/b/'));
        $this->assertSame('/1-a/', $store->routeToPath('a'));
        $this->assertSame('/_c/', $store->routeToPath('/_c/'));
        $this->assertNull($store->routeToPath('/1-a/'));
        $this->assertNull($store->routeToPath('/b/'));
    }

    /**
     * @param array{relativePath: string, route: string, parent: string, slug: string, num: int|null} $expected
     */
    #[DataProvider('providePaths')]
    public function testPositionIsObtainedFromThePath(string $path, array $expected): void
    {
        $this->assertSame($expected, $this->storeOf($this->pagesFromFiles([]))->describe($path));
    }

    /**
     * @return iterable<string, array{string, array{relativePath: string, route: string, parent: string, slug: string, num: int|null}}>
     */
    public static function providePaths(): iterable
    {
        yield 'first level' => ['/3-blog/', ['relativePath' => '/3-blog/', 'route' => '/blog/', 'parent' => '/', 'slug' => 'blog', 'num' => 3]];
        yield 'without number' => ['/about/', ['relativePath' => '/about/', 'route' => '/about/', 'parent' => '/', 'slug' => 'about', 'num' => null]];
        yield 'nested' => ['/3-blog/20260101-a-1/', ['relativePath' => '/3-blog/20260101-a-1/', 'route' => '/blog/a-1/', 'parent' => '/blog/', 'slug' => 'a-1', 'num' => 20260101]];
    }

    public function testContentFilesAreReadOnlyOnceUntilTheyChange(): void
    {
        $pages = $this->pagesFromFiles(['a/default.md' => self::PAGE]);
        $file = $pages->path() . 'a/default.md';
        $store = $this->storeOf($pages);
        Clock::advance(1);

        $read = static fn(): ?ContentFile => $store->find('/a/', null)['contentFile'];

        $contentFile = $read();
        $this->assertInstanceOf(ContentFile::class, $contentFile);
        $this->assertSame($contentFile, $read());

        file_put_contents($file, "---\ntitle: New\n---\n");
        Clock::stamp($file);
        $this->assertSame(['title' => 'New'], $read()?->frontmatter());

        unlink($file);
        $this->assertNull($read());
    }

    public function testRevisionIsMissingRightAfterAChange(): void
    {
        $pages = $this->pagesFromFiles(['a/default.md' => self::PAGE]);
        $store = $this->storeOf($pages);

        file_put_contents($pages->path() . 'a/default.md', self::PAGE);
        $this->assertNull($store->revision());

        // The time is the real one, to check the changes made by the file system without the clock of the tests
        time_sleep_until(time() + 1.05);
        $revision = $store->revision();
        $this->assertNotNull($revision);
        $this->assertSame($revision, $store->revision());

        file_put_contents($pages->path() . 'a/default.md', "---\ntitle: New\n---\n");
        $this->assertNull($store->revision());

        Clock::advance(1);
        $newRevision = $store->revision();
        $this->assertNotNull($newRevision);
        $this->assertNotSame($revision, $newRevision);
    }

    /**
     * @param list<string>                             $files
     * @param array{string|null, list<string>, string} $expected
     */
    #[DataProvider('contentFilesProvider')]
    public function testContentIsReadInTheRequestedLanguage(
        array $files,
        ?string $language,
        array $expected,
        ?string $filename,
    ): void {
        $paths = array_map(fn(string $file): string => "a/{$file}", $files);
        $pages = $this->pagesFromFiles(['a/image.svg' => '<svg/>'] + array_fill_keys($paths, "---\ntitle: A\n---\n"));

        $content = $this->storeOf($pages)->find('/a/', $language);

        // The order of the languages depends on the file system
        sort($content['languages']);

        $this->assertSame($expected, [$content['language'], $content['languages'], $content['template']]);
        $this->assertSame($filename, $content['contentFile'] !== null ? basename($content['contentFile']->path()) : null);
    }

    /**
     * @return iterable<string, array{list<string>, string|null, array{string|null, list<string>, string}, string|null}>
     */
    public static function contentFilesProvider(): iterable
    {
        $files = ['default.en.md', 'default.it.md'];

        yield 'requested language' => [$files, 'it', ['it', ['en', 'it'], 'default'], 'default.it.md'];
        yield 'first language' => [$files, 'fr', ['en', ['en', 'it'], 'default'], 'default.en.md'];
        yield 'no language requested' => [$files, null, ['en', ['en', 'it'], 'default'], 'default.en.md'];
        yield 'file without language' => [['default.en.md', 'default.md'], 'it', [null, ['en'], 'default'], 'default.md'];
        yield 'missing template before' => [['a-missing.md', 'default.md'], null, [null, [], 'default'], 'default.md'];
        yield 'missing template after' => [['default.md', 'missing.md'], null, [null, [], 'default'], 'default.md'];
        yield 'only a missing template' => [['missing.md'], null, [null, [], 'default'], 'missing.md'];
        yield 'no content files' => [[], 'en', [null, [], 'default'], null];
    }

    public function testFilesWithoutFrontmatterHaveOnlyTheContent(): void
    {
        $content = $this->storeOf($this->pagesFromFiles(['a/default.en.md' => 'Text']))->find('/a/', null);

        $this->assertSame(['en', ['en'], [], 'Text'], [
            $content['language'],
            $content['languages'],
            $content['contentFile']?->frontmatter(),
            $content['contentFile']?->content(),
        ]);
    }

    public function testPagesAreInsertedOnlyIfMissing(): void
    {
        $store = $this->storeOf($pages = $this->pagesFromFiles(['a/default.md' => self::PAGE, 'folder/image.svg' => '<svg/>']));
        FileSystem::createDirectory($pages->path() . 'empty');

        foreach (['/b/c/', '/empty/'] as $path) {
            $store->insert($path, 'default', 'en', ['title' => 'New'], 'Text');

            $content = $store->find($path, null);
            $this->assertSame('en', $content['language']);
            $this->assertSame(['title' => 'New'], $content['contentFile']?->frontmatter());
        }

        foreach (['/a/', '/folder/'] as $path) {
            $this->captureException(InvalidArgumentException::class, fn() => $store->insert($path, 'default', null, ['title' => 'New'], ''));
        }

        $this->assertSame(['title' => 'T'], $store->find('/a/', null)['contentFile']?->frontmatter());
    }

    /**
     * @param array<string, mixed> $frontmatter
     */
    #[DataProvider('provideFrontmatters')]
    public function testWrittenContentCanBeReadAgain(array $frontmatter): void
    {
        $store = $this->storeOf($this->pagesFromFiles([]));
        $store->insert('/page/', 'default', null, $frontmatter, 'Content');
        $contentFile = $store->find('/page/', null)['contentFile'];

        $this->assertSame($frontmatter, $contentFile?->frontmatter());
        $this->assertSame('Content', $contentFile->content());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideFrontmatters(): iterable
    {
        yield 'empty' => [[]];
        yield 'values' => [['title' => 'Page', 'tags' => ['a', 'b']]];
        yield 'delimiter in a value' => [['title' => '---']];
        yield 'multiline value at the end' => [['title' => 'Page', 'text' => "First\nSecond"]];
        yield 'multiline value ending with a newline' => [['title' => 'Page', 'text' => "First\nSecond\n"]];
        yield 'multiline value ending with empty lines' => [['title' => 'Page', 'text' => "First\nSecond\n\n\n"]];
        yield 'multiline value with a delimiter at the end' => [['title' => 'Page', 'text' => "First\n---\nSecond"]];
    }

    public function testPagesAreUpdatedAndMoved(): void
    {
        $store = $this->storeOf($pages = $this->pagesFromFiles(['a/default.en.md' => self::PAGE, 'a/default.it.md' => self::PAGE]));

        $store->update('/a/', 'default', 'en', ['title' => 'New'], '');
        $this->assertSame(['title' => 'New'], $store->find('/a/', 'en')['contentFile']?->frontmatter());

        $store->update('/a/', 'post', 'en', ['title' => 'Moved'], '', '/1-b/');
        $this->assertFalse($store->exists('/a/'));
        $this->assertTrue($store->exists('/1-b/'));
        $this->assertSame(['default.it.md', 'post.en.md'], $this->filesIn($pages->path() . '1-b'));

        $this->expectException(InvalidArgumentException::class);
        $store->update('/a/', 'default', 'en', [], '');
    }

    /**
     * @return list<string>
     */
    private function filesIn(string $directory): array
    {
        $files = iterator_to_array(FileSystem::listFiles($directory), false);
        sort($files);
        return $files;
    }

    private function storeOf(Pages $pages): PagesStore
    {
        return new PagesStore($pages->path(), '.md', App::instance()->templates());
    }
}
