<?php

namespace Formwork\Tests\Unit\Pages;

use ArrayObject;
use Formwork\App;
use Formwork\Cache\ArrayCache;
use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Languages\Languages;
use Formwork\Pages\Events\PageLoadedEvent;
use Formwork\Pages\Exceptions\PageNotFoundException;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PageQuery;
use Formwork\Pages\Pages;
use Formwork\Pages\PaginationFactory;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Pages\Store\ContentFile;
use Formwork\Pages\Store\PagesStore;
use Formwork\Parsers\Yaml;
use Formwork\Schemes\Schemes;
use Formwork\Tests\Clock;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Stringable;
use UnexpectedValueException;

#[CoversClass(InvalidContentException::class)]
#[CoversClass(Pages::class)]
#[CoversClass(PageQuery::class)]
#[CoversClass(PagesStore::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PagesTest extends TestCase
{
    use BuildsPages;

    private ArrayCache $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = new ArrayCache();
    }

    public function testItemsHaveTheDataOfThePages(): void
    {
        $pages = $this->pagesFromFiles([
            '1-about/default.md'               => "---\ntitle: About\n---\nText",
            '10-last/default.md'               => "---\ntitle: Last\n---\n",
            '2-blog/default.md'                => "---\ntitle: Blog\nseo.title: Nested\n---\n",
            '2-blog/20240101-Hello/default.md' => "---\ntitle: Hello\n---\n",
            '2-blog/20240101-Hello/image.jpg'  => '',
            '2-blog/other/missing-template.md' => "---\ntitle: Other\n---\n",
            'folder/child/default.en.md'       => "---\ntitle: Child\n---\n",
            'folder/child/default.it.md'       => "---\ntitle: Figlio\n---\n",
            'text/default.md'                  => 'No frontmatter',
            'unclosed/default.md'              => "---\ntitle: Unclosed\n",
            '_draft/default.md'                => "---\ntitle: Draft\n---\n",
            '.hidden/default.md'               => "---\ntitle: Hidden\n---\n",
        ]);

        $expected = [];
        foreach ($pages->all() as $page) {
            $this->assertInstanceOf(Page::class, $page);
            $expected[(string) $page->route()] = $this->describePage($page);
        }

        $actual = [];
        $fields = ['relativePath', 'route', 'slug', 'num', 'template', 'language', 'lastModifiedTime', 'content', 'title'];

        foreach ($this->contentType($pages)->query()->select(...$fields)->toArray() as $id => $values) {
            $actual[$id] = array_values($values);
        }

        $this->assertCount(7, $expected);
        $this->assertSame($expected, $actual);
    }

    public function testPagesCanBeQueried(): void
    {
        $pages = $this->pagesFromFixture();
        $contentType = $this->contentType($pages);

        $this->assertCount($pages->all()->count(), $contentType->query());
        $this->assertSame(['/blog/hello-world/'], $pages->where('parent', '/blog/')->get()->keys());
        $this->assertSame(['/blog/hello-world/'], $contentType->where('parent', '/blog/')->get()->keys());

        touch($pages->path() . 'parent/child/page.md', time() + 100);
        $this->assertSame('/parent/child/', $pages->query()->sortBy('lastModifiedTime', SORT_DESC)->get()->keys()[0]);
    }

    public function testCollectionsContainTheSamePages(): void
    {
        $pages = $this->pagesFromFixture();
        $page = $pages->find('/blog/hello-world/');

        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame($page, $pages->all()->get('/blog/hello-world/'));
        $this->assertSame($page, $pages->where('route', '/blog/hello-world/')->first());
    }

    public function testValuesAreTheOnesOfThePages(): void
    {
        $pages = $this->pagesFromFiles([
            '1-a/page.md'          => "---\ntitle: A\nlisted: null\n---\n",
            'b/blog.md'            => "---\ntitle: B\nstatus: draft\nmetadata:\n    author: Me\n---\n",
            'b/20260101-c/post.md' => "---\ntitle: C\nlisted: false\n---\n",
        ]);
        $contentType = $this->contentType($pages);
        $rawValue = new ReflectionMethod(Page::class, 'rawValue');
        $value = new ReflectionMethod($contentType, 'value');

        foreach (new ReflectionMethod($contentType, 'read')->invoke($contentType) as $route => $item) {
            $page = $this->pageAt($pages, $route);

            foreach (['status', 'publishDate', 'routable', 'listed', 'cacheable', 'metadata', 'responseStatus', 'summary', 'postsPerPage'] as $key) {
                $this->assertSame($rawValue->invoke($page, $key), $value->invoke($contentType, $item, $key), "{$route} {$key}");
            }

            $this->assertSame($page->published(), $item['published'], $route);
            $this->assertSame($page->allowsChildren(), $item['allowsChildren'], $route);
        }

        $this->assertSame(['/a/', '/b/c/'], $contentType->where('status', 'published')->get()->keys());
        $this->assertSame(['/b/'], $contentType->where('listed', true)->get()->keys());
        $this->assertSame(['/a/', '/b/'], $contentType->where('allowsChildren', true)->get()->keys());
        $this->assertSame(['/b/'], $contentType->where('postsPerPage', 5)->get()->keys());
    }

    public function testQueriesAndCollectionsHaveTheSameFilters(): void
    {
        $pages = $this->pagesFromFiles([
            'a/page.md' => "---\ntitle: A\n---\n",
            'b/page.md' => "---\ntitle: B\nstatus: draft\n---\n",
            'c/page.md' => "---\ntitle: C\nlisted: false\n---\n",
            'd/page.md' => "---\ntitle: D\nroutable: false\n---\n",
        ]);

        foreach (['published' => ['/a/', '/c/', '/d/'], 'listed' => ['/a/', '/b/', '/d/'], 'routable' => ['/a/', '/b/', '/c/']] as $method => $expected) {
            $this->assertSame($expected, $pages->query()->{$method}()->get()->keys(), $method);
            $this->assertSame($expected, $pages->all()->{$method}()->keys(), $method);
        }

        $this->assertSame(['/a/'], $pages->query()->published()->listed()->routable()->get()->keys());
        $this->assertSame(['/a/', '/c/', '/d/'], $pages->all()->filterBy('published')->keys());
        $this->assertCount(4, $pages->all()->filterBy('allowsChildren', true));
        $this->assertArrayNotHasKey('published', $this->pageAt($pages, '/a/')->toArray());
    }

    public function testQueriesDoNotCreateThePages(): void
    {
        $pages = $this->pagesFromFiles([
            'a/page.md'   => "---\ntitle: A\n---\n",
            'a/b/page.md' => "---\ntitle: B\n---\n",
            'c/page.md'   => "---\ntitle: C\nstatus: draft\n---\n",
        ]);
        $loaded = new ArrayObject();
        App::instance()->events()->on('pageLoaded', static function (PageLoadedEvent $event) use ($loaded): void {
            $loaded->append($event->page()->route());
        });
        $contentType = $this->contentType($pages);

        $this->assertSame(['/a/', '/a/b/'], $contentType->where('status', 'published')->ids()->toArray());
        $this->assertCount(0, $loaded);

        $this->assertSame(['/a/b/'], $contentType->where('parent', '/a/')->where('published', true)->ids()->toArray());
        $this->assertCount(3, $contentType->where('allowsChildren', true)->select('published'));
        $this->assertCount(0, $loaded);

        // Only the pages found are created, along with their parent
        $this->assertCount(1, $contentType->where('parent', '/a/')->where('published', true)->get());
        $this->assertSame(['/a/', '/a/b/'], $loaded->getArrayCopy());
    }

    public function testChangesNotSavedYetAreIgnored(): void
    {
        $pages = $this->pagesFromFiles(['a/page.md' => "---\ntitle: A\n---\n"]);
        $pages->find('/a/')?->set('status', 'draft');

        $this->assertSame(['/a/'], $pages->where('published', true)->ids()->toArray());
        $this->assertSame(['/a/' => ['published' => true]], $pages->query()->select('published')->toArray());
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideDateConditions')]
    public function testDatesAreComparedInAnyFormat(array $expected, string $operator, int|string|null $value): void
    {
        $contentType = $this->contentType($this->pagesFromFiles([
            'a/page.md' => "---\ntitle: A\npublishDate: 2025-12-31\n---\n",
            'b/page.md' => "---\ntitle: B\npublishDate: '2026-01-01'\n---\n",
            'c/page.md' => "---\ntitle: C\npublishDate: '2026-01-01 02:30 PM'\n---\n",
            'd/page.md' => "---\ntitle: D\npublishDate: '01/10/2026'\n---\n",
            'e/page.md' => "---\ntitle: E\n---\n",
            'f/page.md' => "---\ntitle: F\npublishDate: wrong\n---\n",
        ]));

        $this->assertSame($expected, $contentType->where('publishDate', $operator, $value)->ids()->toArray());
    }

    /**
     * @return iterable<array{list<string>, string, int|string|null}>
     */
    public static function provideDateConditions(): iterable
    {
        yield [['/b/', '/c/', '/d/'], '>=', '2026-01-01'];
        yield [['/b/'], '=', '2026-01-01'];
        yield [['/a/'], '<', '2026-01-01'];
        yield [['/c/', '/d/'], '>', '2026-01-01 12:00 AM'];
        yield [['/b/', '/c/', '/d/'], '>=', (int) gmmktime(0, 0, 0, 1, 1, 2026)];
        // Missing dates and wrong ones are the same
        yield [['/e/', '/f/'], '=', null];
    }

    public function testValuesAreComparedByTheTypeOfTheirField(): void
    {
        $contentType = $this->contentType($this->pagesFromFiles([
            'a/blog.md' => "---\ntitle: 2026\npostsPerPage: '10'\nroutable: 'no'\n---\n",
            'b/blog.md' => "---\ntitle: B\npostsPerPage: 9\n---\n",
            'c/post.md' => "---\ntitle: C\ntaxonomy:\n    tag: 'One, Two'\n---\n",
            'd/post.md' => "---\ntitle: D\ntaxonomy:\n    tag: [Two]\n---\n",
        ]));

        $this->assertSame(['/a/'], $contentType->where('title', '2026')->get()->keys());
        $this->assertSame(['/a/'], $contentType->where('postsPerPage', '>', 9)->get()->keys());
        $this->assertSame(['/a/'], $contentType->where('routable', false)->get()->keys());
        $this->assertSame(['/c/'], $contentType->where('taxonomy.tag', 'contains', 'One')->get()->keys());
        $this->assertSame(['/c/', '/d/'], $contentType->where('taxonomy.tag', 'contains', 'Two')->get()->keys());
        $this->assertSame(['/b/', '/a/'], $contentType->where('template', 'blog')->sortBy('postsPerPage')->get()->keys());
    }

    /**
     * @param array<string, string> $sort
     */
    #[DataProvider('provideChildrenSort')]
    public function testChildrenAreQueriedInTheSameOrderOfTheirCollection(array $sort): void
    {
        $this->useOptions(['children' => ['sort' => $sort]]);

        $pages = $this->pagesFromFiles([
            '1-a/page.md'        => "---\ntitle: b 10\npublishDate: '2026-01-01'\n---\n",
            '10-b/page.md'       => "---\ntitle: B 9\npublishDate: 2025-12-31\n---\n",
            '2-c/page.md'        => "---\ntitle: C\npublishDate: wrong\n---\n",
            '2-c/nested/page.md' => "---\ntitle: A\n---\n",
            'D/page.md'          => "---\ntitle: d\n---\n",
            'e/page.md'          => "---\ntitle: É\npublishDate: '2026-01-01'\n---\n",
            '_hidden/page.md'    => "---\ntitle: Hidden\n---\n",
            'wrong/page.md'      => "---\ntitle: Unclosed\n",
        ]);

        touch($pages->path() . '2-c/page.md', (int) gmmktime(0, 0, 0, 6, 1, 2025));
        touch($pages->path() . 'D/page.md', (int) gmmktime(0, 0, 0, 1, 5, 2026));

        $contentType = $this->contentType($pages);

        $this->assertCount(5, $contentType->childrenOf(null));
        $this->assertSame($contentType->childrenOf(null)->keys(), $contentType->query()->childrenOf(null)->ids()->toArray());
        $this->assertSame(['/c/nested/'], $contentType->query()->childrenOf($this->pageAt($contentType, '/c/'))->ids()->toArray());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideChildrenSort(): iterable
    {
        yield 'directories' => [[]];
        yield 'date' => [['publishDate' => 'desc']];
        yield 'date and title' => [['publishDate' => 'asc', 'title' => 'desc']];
        yield 'title' => [['title' => 'asc']];
        yield 'number' => [['num' => 'desc']];
        yield 'template' => [['template' => 'desc']];
    }

    public function testChildrenAreSortedByNumbersWithDecimals(): void
    {
        $this->useOptions(['children' => ['sort' => ['postsPerPage' => 'asc']]]);

        $pages = $this->contentType($this->pagesFromFiles([
            'a/blog.md' => "---\ntitle: A\npostsPerPage: 10.5\n---\n",
            'b/blog.md' => "---\ntitle: B\n---\n",
            'c/blog.md' => "---\ntitle: C\npostsPerPage: 0.5\n---\n",
            'd/blog.md' => "---\ntitle: D\npostsPerPage: 0.25\n---\n",
            'e/blog.md' => "---\ntitle: E\npostsPerPage: -1.5\n---\n",
        ]));

        $this->assertSame(['/e/', '/d/', '/c/', '/b/', '/a/'], $pages->childrenOf(null)->keys());
        $this->assertSame($pages->childrenOf(null)->keys(), $pages->query()->childrenOf(null)->ids()->toArray());
    }

    public function testInvalidDirectionsOfTheChildrenAreRejected(): void
    {
        $this->useOptions(['children' => ['sort' => ['title' => 'down']]]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid option "children.sort.title" in the scheme "content.pages"');
        $this->pagesFromFixture()->query()->childrenOf(null);
    }

    public function testQueriesArePaginatedCreatingOnlyTheirPages(): void
    {
        $files = [];

        foreach (range(1, 7) as $i) {
            $files["{$i}-page-{$i}/page.md"] = "---\ntitle: Page {$i}\nstatus: " . ($i === 2 ? 'draft' : 'published') . "\n---\n";
        }

        $pages = $this->pagesFromFiles($files);
        Clock::advance(1);
        $contentType = $this->contentType($pages);
        $query = $contentType->query()->childrenOf(null)->where('status', 'published');

        $loaded = [];
        App::instance()->events()->on('pageLoaded', function (PageLoadedEvent $pageLoadedEvent) use (&$loaded): void {
            $loaded[] = $pageLoadedEvent->page()->route();
        });

        $pageCollection = $query->paginate(4, 2);

        $this->assertSame(['/page-6/', '/page-7/'], $pageCollection->keys());
        $this->assertSame(['/page-6/', '/page-7/'], $loaded);
        $this->assertSame(2, $pageCollection->pagination()->currentPage());
        $this->assertSame(2, $pageCollection->pagination()->pages());

        // The result is the same for all the page numbers, the ones which do not exist included
        $this->assertSame(['/page-1/', '/page-3/', '/page-4/', '/page-5/'], $query->paginate(4, 0)->keys());
        $this->assertSame(['/page-6/', '/page-7/'], $query->paginate(4, 100)->keys());
        $this->assertCount(1, $this->cache);

        $this->assertSame([], $query->where('title', 'Missing')->paginate(4, 1)->keys());
    }

    public function testQueriesAreFilteredByTaxonomy(): void
    {
        $pages = $this->pagesFromFiles([
            'a/post.md' => "---\ntitle: A\ntaxonomy:\n    tag: [Rock Music, Live]\n---\n",
            'b/post.md' => "---\ntitle: B\ntaxonomy:\n    tag: 'rock music, Studio'\n---\n",
            'c/post.md' => "---\ntitle: C\ntaxonomy:\n    tag: [Studio]\n    place: [Rome]\n---\n",
            'd/post.md' => "---\ntitle: D\n---\n",
        ]);
        Clock::advance(1);
        $contentType = $this->contentType($pages);
        $query = $contentType->query();
        $find = static fn(array $taxonomy, bool $slug = true): array => $query->havingTaxonomy($taxonomy, $slug)->ids()->toArray();

        // Terms can be written in different ways
        $this->assertSame(['/a/', '/b/'], $find(['tag' => ['rock-music']]));
        $this->assertSame(['/a/'], $find(['tag' => ['Rock Music']], false));
        $this->assertSame(['/a/', '/b/', '/c/'], $find(['tag' => ['live', 'studio']]));
        $this->assertSame(['/c/'], $find(['tag' => ['studio'], 'place' => ['rome']]));

        $this->assertSame(['Rock Music', 'Live', 'rock music', 'Studio'], $contentType->taxonomyTerms('tag'));
        $this->assertSame([], $contentType->taxonomyTerms('missing'));

        $cached = count($this->cache);
        $this->assertSame([], $find(['tag' => ['missing']]));
        $this->assertSame([], $find(['tag' => ['another']]));
        $this->assertCount($cached + 1, $this->cache, 'Missing terms do not fill the cache');
    }

    public function testPagesRespondToTheRoutesTheyDefine(): void
    {
        $pages = $this->contentType($this->pagesFromFiles([
            'a/page.md' => "---\ntitle: A\nroutes:\n    canonical: about-us\n    aliases:\n        - /old/\n        - b\n        - contacts/perché\n---\n",
            'b/page.md' => "---\ntitle: B\nroutes:\n    aliases: [about-us, /old/, /b-old/]\n---\n",
            'c/page.md' => "---\ntitle: C\nroutes: /wrong/\n---\n",
            'd/page.md' => "---\ntitle: D\ncanonicalRoute: /written-before/\n---\n",
        ]));

        $expected = [
            '/a/'               => '/a/',
            '/about-us/'        => '/a/',
            'about-us'          => '/a/',
            '/old/'             => '/a/',
            '/b/'               => '/b/',
            '/b-old/'           => '/b/',
            '/contacts/perché/' => '/a/',
            '/written-before/'  => '/d/',
            '/wrong/'           => null,
            '/missing/'         => null,
            ''                  => null,
        ];

        foreach ($expected as $route => $id) {
            $this->assertSame($id, $pages->resolve((string) $route)?->route(), "Route {$route}");
        }
    }

    public function testMissingRoutesDoNotFillTheCache(): void
    {
        $pages = $this->pagesFromFiles(['a/page.md' => "---\ntitle: A\n---\n", 'b/page.md' => "---\ntitle: B\nroutes:\n    aliases: [/old/]\n---\n"]);
        Clock::advance(1);
        $contentType = $this->contentType($pages);

        $this->assertSame('/b/', $contentType->resolve('/old/')?->route());
        $contentType->resolve('/missing/');
        $contentType->resolve('/another/');

        $this->assertCount(1, $this->cache);
    }

    public function testRoutesOfOtherPagesCannotBeDefined(): void
    {
        $pages = $this->pagesFromFiles([
            'a/page.md' => "---\ntitle: A\nroutes:\n    canonical: /about-us/\n---\n",
            'b/page.md' => "---\ntitle: B\n---\n",
            'c/page.md' => "---\ntitle: C\nroutes:\n    aliases: [/b/]\n---\n",
        ]);
        $page = $this->pageAt($pages, '/b/');

        foreach (['/a/', 'about-us'] as $route) {
            $page->set('routes.aliases', [$route]);
            $invalidValueException = $this->captureException(InvalidValueException::class, static fn() => $page->save());
            $this->assertInstanceOf(InvalidValueException::class, $invalidValueException);
            $this->assertSame('routeAlreadyUsed', $invalidValueException->getIdentifier());
        }

        $page->setMultiple(['routes.canonical' => '/new/', 'routes.aliases' => ['/b/', '/old/']]);
        $page = $page->save();
        $this->assertSame($page, $pages->resolve('/old/'));

        // Routes already used are reported only when they change
        $page = $this->pageAt($pages, '/c/');
        $page->set('title', 'Changed');
        $page = $page->save();
        $this->assertSame('Changed', $page->title());
    }

    public function testCopiesDoNotHaveTheRoutesOfTheOriginalPage(): void
    {
        $pages = $this->pagesFromFiles([
            'index/page.md' => "---\ntitle: Home\n---\n",
            'error/page.md' => "---\ntitle: Not found\n---\n",
            'a/page.md'     => "---\ntitle: A\nroutes:\n    canonical: /about-us/\n---\n",
        ]);

        $duplicate = $this->pageAt($pages, '/a/')->duplicate();

        $this->assertNull($duplicate->canonicalRoute());
        $this->assertArrayNotHasKey('routes', (array) $duplicate->contentFile()?->frontmatter());
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('pageChangesProvider')]
    public function testValuesWithoutAFieldAreKept(array $values): void
    {
        $custom = [
            'summary'  => 'Text',
            'empty'    => '',
            'null'     => null,
            'disabled' => false,
            'list'     => [],
            'nested'   => ['a' => 1, 'b' => '', 'c' => null, 'd' => [['e' => []]]],
        ];

        $pages = $this->pagesFromFiles([
            'index/page.md' => "---\ntitle: Home\n---\n",
            'error/page.md' => "---\ntitle: Not found\n---\n",
            'a/page.md'     => "---\n" . Yaml::encode(['title' => 'A'] + $custom) . "---\nContent\n",
            'b/page.md'     => "---\ntitle: B\n---\n",
        ]);
        $page = $this->pageAt($pages, '/a/');

        $written = static fn(Page $page): string => Yaml::encode(array_intersect_key((array) $page->contentFile()?->frontmatter(), $custom));

        $duplicate = $page->duplicate();
        $this->assertSame(Yaml::encode($custom), $written($duplicate));

        $page->setMultiple($values);
        $page->save();
        $this->assertSame(Yaml::encode($custom), $written($page));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function pageChangesProvider(): iterable
    {
        yield 'values' => [['title' => 'Changed', 'content' => 'Changed']];
        yield 'template' => [['template' => 'blog']];
        yield 'parent' => [['parent' => '/b/']];
        yield 'slug' => [['slug' => 'c']];
        yield 'status' => [['status' => 'draft']];
    }

    public function testEmptyRoutesAreNotWritten(): void
    {
        $pages = $this->pagesFromFiles(['a/page.md' => "---\ntitle: A\n---\n", 'b/page.md' => "---\ntitle: B\ncanonicalRoute: /b-new/\nsummary: Text\n---\n"]);

        $page = $this->pageAt($pages, '/a/');
        $page->setMultiple(['title' => 'Changed', 'routes' => []]);
        $page = $page->save();
        $this->assertSame(['title' => 'Changed', 'status' => 'published', 'routable' => true, 'listed' => true, 'cacheable' => true], $page->contentFile()?->frontmatter());

        // The key used before Formwork 3.0 is replaced when the page changes
        $page = $this->pageAt($pages, '/b/');
        $page->set('title', 'Changed');
        $page = $page->save();
        $this->assertSame(['title' => 'Changed', 'routes' => ['canonical' => '/b-new/'], 'summary' => 'Text', 'status' => 'published', 'routable' => true, 'listed' => true, 'cacheable' => true], $page->contentFile()?->frontmatter());
    }

    public function testStatusChangesWithTime(): void
    {
        $date = static fn(int $time): string => date('Y-m-d h:i A', $time);
        $now = time();
        $pages = $this->pagesFromFiles([
            'a/page.md' => "---\ntitle: A\n---\n",
            'b/page.md' => "---\ntitle: B\nstatus: draft\npublishDate: {$now}\n---\n",
            'c/page.md' => "---\ntitle: C\npublishDate: '{$date($now - 3600)}'\nunpublishDate: '{$date($now + 7200)}'\n---\n",
            'd/page.md' => "---\ntitle: D\nunpublishDate: '{$date($now - 3600)}'\n---\n",
            'e/page.md' => "---\ntitle: E\npublishDate: wrong\n---\n",
            'f/page.md' => sprintf("---\ntitle: F\nstatus: scheduled\npublishDate: %d\n---\n", $now + 4),
        ]);
        Clock::advance(1);

        $contentType = $this->contentType($pages);
        $query = $contentType->where('published', true);

        $this->assertSame(['/a/', '/c/'], $query->ids()->toArray());
        $this->assertSame(['/a/', '/c/'], $pages->all()->published()->keys());
        $this->assertCount(1, $this->cache);
        $this->assertSame($now + 5, new ReflectionProperty($contentType, 'expiration')->getValue($contentType));

        // The cached result and the items already read expire even if the files are the same
        Clock::advance(5);
        $this->assertSame(['/a/', '/c/', '/f/'], $query->ids()->toArray());
        $this->assertSame(['/a/', '/c/', '/f/'], $this->pagesFromPath($pages->path())->all()->published()->keys());
    }

    public function testCachedResultsDependOnLanguageAndSchemesUnlessOnlyPathsAreUsed(): void
    {
        $contentType = $this->contentType($this->pagesFromFiles(['a/page.md' => "---\ntitle: A\n---\n"]));
        $context = new ReflectionMethod($contentType, 'context');

        $this->assertSame(['path'], array_keys($context->invoke($contentType, ['route', 'num'])));
        $this->assertSame(['path', 'language', 'dates', 'statuses', 'schemes'], array_keys($context->invoke($contentType, ['route', 'title'])));
    }

    public function testPagesUnderAnotherOneAreFoundWithoutReadingTheOthers(): void
    {
        $pages = $this->pagesFromFiles([
            '1-a/default.md'       => "---\ntitle: T\n---\n",
            '1-a/10-x/default.md'  => "---\ntitle: T\n---\n",
            '1-a/9-y/default.md'   => "---\ntitle: T\n---\n",
            '1-a/9-y/z/default.md' => "---\ntitle: T\n---\n",
            'b/default.md'         => "---\ntitle: T\n---\n",
        ]);
        $contentType = $this->contentType($pages);

        $this->assertSame(['/a/y/', '/a/x/'], $this->pageAt($contentType, '/a/')->children()->keys());
        $this->assertSame(['/a/y/', '/a/y/z/', '/a/x/'], $this->pageAt($contentType, '/a/')->descendants()->keys());
        $this->assertSame(['/a/', '/b/'], $contentType->childrenOf(null)->keys());
        $this->assertSame(['/a/', '/a/y/', '/a/y/z/', '/a/x/', '/b/'], $contentType->all()->keys());
        $this->assertCount(0, $this->cache);

        // Queries give the same pages
        $this->assertSame(['/a/y/', '/a/x/'], $contentType->where('parent', '/a/')->get()->keys());
        $this->assertSame(['/a/y/', '/a/y/z/', '/a/x/'], $contentType->where('parent', 'starts with', '/a/')->get()->keys());
        $this->assertSame($contentType->all()->keys(), $contentType->query()->get()->keys());
    }

    public function testPagesAreFoundByRoute(): void
    {
        $pages = $this->pagesFromFiles([
            '1-a/default.md'   => "---\ntitle: A\n---\n",
            '1-a/b/default.md' => "---\ntitle: B\n---\n",
            '_c/default.md'    => "---\ntitle: C\n---\n",
        ]);
        $path = $pages->path();
        $find = fn(string $route): ?string => $this->contentType($pages)->find($route)?->relativePath();

        $this->assertSame('/1-a/b/', $find('/a/b/'));
        // Pages which are not listed are found too
        $this->assertSame('/_c/', $find('/_c/'));
        $this->assertNull($find('/x/'));

        // The changes made by other programs are detected
        rename($path . '1-a', $path . '5-a');
        $this->assertSame('/5-a/b/', $find('/a/b/'));
        $this->assertSame('/5-a/', $find('/a/'));
    }

    public function testPagesAreTheSameUntilTheyAreMoved(): void
    {
        $pages = $this->pagesFromFiles([
            '1-a/default.md'   => "---\ntitle: A\n---\n",
            '1-a/b/default.md' => "---\ntitle: B\n---\n",
        ]);
        $path = $pages->path();
        $contentType = $this->contentType($pages);

        $page = $contentType->find('/a/');
        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame($page, $contentType->find('/a/'));
        $this->assertSame($page, $this->pageAt($contentType, '/a/'));
        $this->assertSame($page, $contentType->all()->first());

        rename($path . '1-a', $path . '2-a');
        $this->assertSame(['/2-a/', '/2-a/b/'], array_map(
            static fn(string $route): ?string => $contentType->find($route)?->relativePath(),
            ['/a/', '/a/b/'],
        ));
    }

    public function testDeletedPagesCanBeSavedAgain(): void
    {
        $pages = $this->pagesFromFiles(['a/page.md' => "---\ntitle: A\n---\n", 'index/page.md' => "---\ntitle: Index\n---\n", 'error/page.md' => "---\ntitle: Error\n---\n"]);

        $page = $this->pageAt($pages, '/a/');
        $page->delete();
        $this->assertNull($pages->find('/a/'));

        $page->set('slug', 'b');
        $page->save();

        $this->assertNull($pages->find('/a/'));
        $this->assertSame('A', $this->pageAt($pages, '/b/')->title());
    }

    public function testPagesMovedBySavingThemLeaveTheirPath(): void
    {
        $pages = $this->pagesFromFiles([
            'a/default.md'     => "---\ntitle: A\n---\n",
            'index/default.md' => "---\ntitle: Index\n---\n",
            'error/default.md' => "---\ntitle: Error\n---\n",
        ]);
        $page = $this->pageAt($pages, '/a/');

        $page->set('slug', 'b');
        $this->pagesOf($page)->save($page);

        $this->assertNull($pages->find('/a/'));
        $this->assertSame('A', $this->pageAt($pages, '/b/')->title());
    }

    public function testPagesInAnotherLanguageTakeThePlaceOfTheCurrentOnes(): void
    {
        $pages = $this->pagesFromFiles([
            'a/default.en.md' => "---\ntitle: Hello\n---\n",
            'a/default.it.md' => "---\ntitle: Ciao\n---\n",
        ]);
        $contentType = $this->contentType($pages, 'en');

        $this->assertSame('Hello', $contentType->find('/a/')?->title());
        $page = $this->pageAt($contentType, '/a/', 'it');
        $this->assertSame('Ciao', $page->title());
        $this->assertSame($page, $contentType->find('/a/'));
        $this->assertSame($page, $this->pageAt($contentType, '/a/', 'it'));
    }

    public function testQueriesCanBeIterated(): void
    {
        $pages = $this->pagesFromFixture();
        $query = $pages->where('parent', '/blog/');

        foreach ($query as $route => $page) {
            $this->assertSame($pages->find($route), $page);
        }

        $this->assertSame(['/blog/hello-world/'], array_keys(iterator_to_array($query)));
    }

    public function testCachedResultsAreUpdatedWhenFilesAreEditedInPlace(): void
    {
        $pages = $this->pagesFromFiles([
            'a/default.md' => "---\ntitle: One\n---\n",
            'b/default.md' => "---\ntitle: Two\n---\n",
        ]);
        $query = $this->contentType($pages)->where('title', 'One');

        Clock::advance(1);
        $this->assertCount(1, $query);
        $this->assertCount(1, $this->cache);

        file_put_contents($pages->path() . 'b/default.md', "---\ntitle: One\n---\n");
        Clock::stamp($pages->path() . 'b/default.md');
        $this->assertCount(2, $query);

        Clock::advance(1);
        $this->assertCount(2, $query);
        rename($pages->path() . 'b', $pages->path() . '_b');
        Clock::stamp($pages->path());
        $this->assertCount(1, $query);
    }

    public function testChangesAreDetectedByTheSameContentType(): void
    {
        $pages = $this->pagesFromFiles([
            'a/default.md'   => "---\ntitle: A\n---\n",
            'a/b/default.md' => "---\ntitle: B\n---\n",
        ]);
        $path = $pages->path() . 'a/';
        $contentType = $this->contentType($pages);
        $titles = fn(): array => array_column($contentType->query()->select('title')->toArray(), 'title');

        $changes = [
            [fn() => null, ['A', 'B'], []],
            [
                fn() => [file_put_contents($path . 'b/default.md', "---\ntitle: X\n---\n"), mkdir($path . 'c')],
                ['A', 'X'],
                ['b/default.md', 'c', ''],
            ],
            [
                fn() => [file_put_contents($path . 'c/default.md', "---\ntitle: C\n---\n"), rename($path . 'b', $path . 'd')],
                ['A', 'C', 'X'],
                ['c/default.md', 'c', ''],
            ],
            [fn() => unlink($path . 'c/default.md'), ['A', 'X'], ['c']],
        ];

        foreach ($changes as [$change, $expected, $changed]) {
            $change();
            Clock::stamp(...array_map(static fn(string $name): string => $path . $name, $changed));
            // Right after the change
            $this->assertSame($expected, $titles());
            // When everything is kept in memory
            Clock::advance(1);
            $this->assertSame($expected, $titles());
            $this->assertSame($expected, $titles());
        }
    }

    public function testResultsAreCachedByLanguageOnlyIfTheyDependOnIt(): void
    {
        $pages = $this->pagesFromFiles([
            'a/default.en.md' => "---\ntitle: Hello\n---\n",
            'a/default.it.md' => "---\ntitle: Ciao\n---\n",
        ]);
        Clock::advance(1);

        foreach (['en' => 0, 'it' => 1, 'fr' => 0] as $language => $count) {
            $this->assertCount($count, $this->contentType($pages, $language)->where('title', 'Ciao'));
        }

        $this->assertCount(3, $this->cache);
        $this->cache->clear();

        foreach (['en', 'it', 'fr'] as $language) {
            $contentType = $this->contentType($pages, $language);
            $this->assertSame(1, $contentType->count());
            $this->assertSame(['/a/'], $contentType->where('parent', '/')->sortBy('num')->ids()->toArray());
            $this->assertSame(['/a/'], $contentType->all()->keys());
        }

        $this->assertCount(2, $this->cache);
    }

    public function testQueriesFollowTheCurrentLanguage(): void
    {
        $pages = $this->pagesFromFiles([
            'a/default.en.md' => "---\ntitle: Hello\n---\n",
            'a/default.it.md' => "---\ntitle: Ciao\n---\n",
        ]);

        foreach (['en' => 'Hello', 'it' => 'Ciao'] as $language => $title) {
            $contentType = $this->contentType($pages, $language);

            $this->assertCount(1, $contentType->where('title', $title));
            $this->assertSame($title, $contentType->find('/a/')?->title());
        }
    }

    public function testRoutesDoNotIncludeTheNumbersOfTheDirectories(): void
    {
        $pages = $this->sitePages();

        foreach (['/first', '/first/', 'first'] as $route) {
            $this->assertSame('First', $pages->find($route)?->title());
        }

        $this->assertSame('Nested', $pages->find('/first/nested')?->title());
        // Number prefixes are not part of the route
        $this->assertSame('Second', $pages->find('/second')?->title());

        foreach (['/2-second', '/1-first', '/missing', '/first/missing', '/missing/nested', '', '//', '/first//nested', '/FIRST'] as $route) {
            $this->assertNull($pages->find($route), $route);
        }
    }

    #[DataProvider('dotRoutesProvider')]
    public function testRoutesWithDotSegmentsNeverEscapeTheContentTree(string $route): void
    {
        $this->assertNull($this->sitePages()->find($route));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dotRoutesProvider(): iterable
    {
        yield 'current directory' => ['/first/./nested'];
        yield 'parent directory' => ['/first/../second'];
        yield 'above the content' => ['/../'];
        yield 'dots only' => ['/..'];
        yield 'encoded dots' => ['/first/%2e%2e/second'];
        yield 'backslash' => ['/first\nested'];
        yield 'null byte' => ["/first\0"];
    }

    public function testIndexAndErrorPagesAreFoundByTheirRoute(): void
    {
        $pages = $this->sitePages();

        $this->assertSame('/index/', $pages->index()->route());
        $this->assertSame($pages->index(), $pages->find('/'));
        $this->assertSame('/error/', $pages->error()->route());
    }

    public function testMissingIndexAndErrorPagesAreReported(): void
    {
        $pages = $this->pagesFromFiles(['first/page.md' => "---\ntitle: First\n---\n"]);

        $this->assertNull($pages->find('/'));
        $this->captureException(PageNotFoundException::class, $pages->index(...));
        $this->captureException(PageNotFoundException::class, $pages->error(...));
    }

    public function testPagesOfTheFirstLevelAreListedInTheOrderOfTheirDirectories(): void
    {
        $pages = $this->sitePages();

        // Directories which start with `_` or without a content file are not listed
        $this->assertSame(['/first/', '/second/', '/error/', '/index/'], $pages->childrenOf(null)->keys());
        $this->assertSame(['/first/', '/first/nested/', '/second/', '/error/', '/index/'], $pages->all()->keys());
        $this->assertSame($pages->find('/first/'), $pages->childrenOf(null)->first());
        $this->assertTrue($this->pageAt($pages, '/first/')->isOrderable());
        $this->assertTrue($this->pagesFromFiles([])->childrenOf(null)->isEmpty());
    }

    public function testAllThePagesAreIteratedAndCounted(): void
    {
        $pages = $this->sitePages();

        $this->assertSame($pages->all()->toArray(), iterator_to_array($pages));
        $this->assertCount(5, $pages);
    }

    public function testTheSchemeOfTheContentTypeDefinesTheOrderOfTheFirstLevel(): void
    {
        $this->useOptions(['children' => ['sort' => ['title' => 'desc']]]);
        $pages = $this->pagesFromFiles([
            '1-a/page.md'      => "---\ntitle: A\n---\n",
            '1-a/1-c/page.md'  => "---\ntitle: C\n---\n",
            '1-a/2-d/page.md'  => "---\ntitle: D\n---\n",
            '2-b/page.md'      => "---\ntitle: B\n---\n",
            'error/default.md' => "---\ntitle: 0\n---\n",
            'index/default.md' => "---\ntitle: 0\n---\n",
        ]);

        $this->assertSame('content.pages', $pages->scheme()->id());
        $this->assertSame(['/b/', '/a/'], array_slice($pages->childrenOf(null)->keys(), 0, 2));

        $page = $this->pageAt($pages, '/a/');
        $this->assertFalse($page->isOrderable());
        $this->assertSame($this->pageAt($pages, '/b/'), $page->previousSibling());
        // The option is only about the first level
        $this->assertSame(['/a/c/', '/a/d/'], $page->children()->keys());
        $this->assertTrue($this->pageAt($pages, '/a/c/')->isOrderable());

        // New pages of a sorted level do not have a position
        $page = new Page(['slug' => 'new', 'title' => 'New'], App::instance(), $pages);
        $this->pagesOf($page)->save($page);
        $this->assertNull($page->num());
        $this->assertDirectoryExists($pages->path() . 'new');
    }

    public function testTheFirstLevelMayNotBeOrderable(): void
    {
        $this->useOptions(['children' => ['orderable' => false]]);
        $pages = $this->pagesFromFiles(['1-a/page.md' => "---\ntitle: A\n---\n"]);

        $this->assertFalse($this->pageAt($pages, '/a/')->isOrderable());
    }

    public function testPagesWithInvalidContentAreSkippedWithTheirSubpages(): void
    {
        $logger = new class extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $messages = [];

            /**
             * @param array<string, mixed> $context
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = sprintf('%s: %s %s', $level, $message, $context['reason']);
            }
        };

        $pages = $this->pagesWithInvalidContent($logger);
        $file = $pages->path() . '2-invalid/default.md';

        $this->assertSame([], $pages->errors());

        $this->assertSame(['/about/', '/blog/', '/blog/post/'], $pages->all()->keys());
        $this->assertSame(['/about/', '/blog/', '/blog/post/'], $pages->query()->ids()->toArray());
        $this->assertSame(['/about/', '/blog/'], $pages->childrenOf(null)->keys());
        $this->assertCount(3, $pages);
        $this->assertNull($pages->resolve('/missing/'));

        $this->assertSame([$file], array_keys($pages->errors()));
        $this->assertCount(1, $logger->messages);
        $this->assertStringStartsWith('warning: Content skipped: {reason} ', $logger->messages[0]);
        $this->assertStringContainsString('2-invalid', $logger->messages[0]);
        $this->assertStringContainsString('at line 2', $logger->messages[0]);
    }

    #[DataProvider('provideInvalidRoutes')]
    public function testPagesWithInvalidContentAreReportedWhenRequested(string $route): void
    {
        $pages = $this->pagesWithInvalidContent();

        try {
            $pages->find($route);
            $this->fail('Expected an exception');
        } catch (InvalidContentException $e) {
            $this->assertSame($pages->path() . '2-invalid/default.md', $e->path());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidRoutes(): iterable
    {
        yield 'the page itself' => ['/invalid/'];
        yield 'a subpage' => ['/invalid/child/'];
    }

    public function testPagesAreSkippedEvenIfTheLogCannotBeWritten(): void
    {
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willThrowException(new RuntimeException('Cannot write'));

        $this->assertCount(2, $this->pagesWithInvalidContent($logger)->childrenOf(null));
    }

    public function testSavingReturnsThePageAsItHasBeenSaved(): void
    {
        $pages = $this->pagesFromFiles(['a/page.md' => "---\ntitle: A\n---\n", 'b/page.md' => "---\ntitle: B\n---\n"]);
        $page = $this->pageAt($pages, '/a/');

        // Without changes there is nothing to read again
        $this->assertSame($page, $page->save());

        $page->set('slug', 'moved');
        $savedPage = $page->save();

        $this->assertNotSame($page, $savedPage);
        $this->assertSame('/moved/', $savedPage->route());
        $this->assertSame($savedPage, $pages->find('/moved/'));
        $this->assertNull($pages->find('/a/'));

        // The given page is still the one which has been moved
        $this->assertSame('/a/', $page->route());
        $invalidValueException = $this->captureException(InvalidValueException::class, static fn() => $page->save());
        $this->assertInstanceOf(InvalidValueException::class, $invalidValueException);
        $this->assertSame('alreadyExists', $invalidValueException->getIdentifier());
    }

    public function testChangesAreComparedWithTheFileAndNotWithTheGivenPage(): void
    {
        $pages = $this->pagesFromFiles(['a/page.md' => "---\ntitle: First\nstatus: published\nroutable: true\nlisted: true\ncacheable: true\n---\n"]);
        $page = $this->pageAt($pages, '/a/');

        foreach (['Second', 'First'] as $title) {
            $page->set('title', $title);
            $page->save();
            $this->assertSame($title, $pages->find('/a/')?->title());
        }
    }

    public function testCreatedPagesAreWrittenOnlyWhenSaved(): void
    {
        $pages = $this->pagesFromFiles(['blog/page.md' => "---\ntitle: Blog\n---\n"]);
        $page = $pages->create(['title' => 'Hello World', 'parent' => '/blog/', 'template' => 'page', 'content' => 'Text']);

        $this->assertCount(0, $pages->where('parent', '/blog/'));

        $page = $page->save();

        $this->assertSame('Text', new ContentFile($page->path() . 'page.md')->content());
        $this->assertSame($page, $pages->find('/blog/hello-world/'));

        $page->set('slug', 'moved');
        $page = $page->save();

        $this->assertSame($page, $pages->find('/blog/moved/'));
    }

    public function testUnknownStatusesAreLoggedOnce(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            $this->stringContains('unknown status'),
            ['status' => 'protected', 'path' => FileSystem::normalizePath('/a/')],
        );

        $pages = $this->pagesFromFiles([
            'a/page.md' => "---\ntitle: A\nstatus: protected\n---\n",
            'b/page.md' => "---\ntitle: B\nstatus: protected\n---\n",
            'c/page.md' => "---\ntitle: C\nstatus: Draft\n---\n",
            'd/page.md' => "---\ntitle: D\n---\n",
        ], $logger);

        $this->assertSame(['/d/'], $pages->query()->published()->ids()->toArray());
    }

    public function testPagesAreListedAgainWhenTheirContentIsCorrected(): void
    {
        $pages = $this->contentType($this->pagesWithInvalidContent());
        $this->assertCount(3, $pages);

        FileSystem::write($pages->path() . '2-invalid/default.md', "---\ntitle: Valid\n---\n");

        $this->assertCount(5, $pages);
        $this->assertSame('Valid', $this->pageAt($pages, '/invalid/')->title());
        $this->assertSame('Child', $this->pageAt($pages, '/invalid/child/')->title());
    }

    public function testPagesCannotBeDeletedWithSkippedSubpages(): void
    {
        $pages = $this->pagesFromFiles([
            'blog/default.md'         => "---\ntitle: Blog\n---\n",
            'blog/invalid/default.md' => "---\ntitle: [\n---\n",
            'about/default.md'        => "---\ntitle: About\n---\n",
        ]);

        $page = $this->pageAt($pages, '/blog/');

        $this->assertFalse($page->hasChildren());
        $this->assertFalse($page->isDeletable());
        $this->assertTrue($this->pageAt($pages, '/about/')->isDeletable());

        $this->expectException(RuntimeException::class);
        $pages->delete($page);
    }

    public function testCopiesDoNotTakeTheSlugOfSkippedPages(): void
    {
        $pages = $this->pagesFromFiles([
            'a/page.md'      => "---\ntitle: A\n---\n",
            'a-copy/page.md' => "---\ntitle: [\n---\n",
        ]);

        $this->assertSame('a-copy-2', $pages->duplicate($this->pageAt($pages, '/a/'))->slug());
    }

    public function testNewPagesDoNotTakeTheNumberOfSkippedOnes(): void
    {
        $pages = $this->pagesFromFiles([
            '1-about/default.md'   => "---\ntitle: About\n---\n",
            '2-invalid/default.md' => "---\ntitle: [\n---\n",
        ]);

        $page = $pages->create(['title' => 'New', 'slug' => 'new', 'template' => 'default']);
        $page = $pages->save($page);

        $this->assertSame(3, $page->num());
    }

    public function testLastModifiedTimeIsThatOfTheContentDirectory(): void
    {
        $pages = $this->sitePages();
        touch($pages->path(), 1_700_000_000);

        $this->assertSame(1_700_000_000, $pages->lastModifiedTime());
    }

    public function testModifiedSinceLooksIntoNestedFiles(): void
    {
        $pages = $this->sitePages();
        $old = time() - 1000;

        foreach (FileSystem::listRecursive($pages->path()) as $item) {
            touch($pages->path() . $item, $old);
        }
        touch($pages->path(), $old);

        $this->assertFalse($pages->modifiedSince($old + 10));

        foreach (['1-first/nested/page.md', '1-first/nested', '1-first'] as $item) {
            touch($pages->path() . $item);
        }

        $this->assertTrue($pages->modifiedSince($old + 10));
    }

    public function testPagesOutsideTheContentAreNotFound(): void
    {
        $contentType = $this->contentType($this->pagesFromFiles([
            'a/default.md'       => "---\ntitle: A\n---\n",
            '.hidden/default.md' => "---\ntitle: H\n---\n",
        ]));

        foreach (['', '/', '/.hidden/', '/1-a/', '/A/', '/a/../a/', '/./a/', '/../', "/a\0/", '/x/'] as $id) {
            $this->assertNull($contentType->find($id), $id);
        }

        $this->assertSame(1, $contentType->count());
    }

    private function sitePages(): Pages
    {
        return $this->pagesFromFiles([
            'index/index.md'           => "---\ntitle: Home\n---\nHome\n",
            'error/error.md'           => "---\ntitle: Error\n---\nNot found\n",
            '1-first/page.md'          => "---\ntitle: First\n---\nFirst\n",
            '1-first/nested/page.md'   => "---\ntitle: Nested\n---\nNested\n",
            '2-second/page.md'         => "---\ntitle: Second\n---\nSecond\n",
            '_hidden/page.md'          => "---\ntitle: Hidden\n---\nHidden\n",
            'no-content/readme.txt'    => 'a directory without a content file',
            'empty-directory/.gitkeep' => '',
        ]);
    }

    /**
     * Use the given options in the scheme of the content type
     *
     * @param array<string, mixed> $options
     */
    private function useOptions(array $options): void
    {
        $app = App::instance();
        $path = TESTS_TMP_PATH . '/pages.yaml';
        FileSystem::write($path, Yaml::encode(['title' => 'Pages', 'options' => $options]));

        $schemes = clone $app->schemes();
        $schemes->load('content.pages', $path);
        TestApplication::replaceService(Schemes::class, $schemes);
    }

    /**
     * @return list<mixed>
     */
    private function describePage(Page $page): array
    {
        return [
            $page->relativePath(), $page->route(), $page->slug(), $page->num(), $page->template()->name(),
            $page->language()?->code(), $page->contentFile()?->lastModifiedTime(), $page->data()['content'], $page->title(),
        ];
    }

    private function pagesWithInvalidContent(?LoggerInterface $logger = null): Pages
    {
        return $this->pagesFromFiles([
            '1-about/default.md'         => "---\ntitle: About\n---\n",
            '2-invalid/default.md'       => "---\ntitle: [\n---\n",
            '2-invalid/child/default.md' => "---\ntitle: Child\n---\n",
            '3-blog/default.md'          => "---\ntitle: Blog\n---\n",
            '3-blog/post/default.md'     => "---\ntitle: Post\n---\n",
        ], $logger);
    }

    private function contentType(Pages $pages, ?string $language = null): Pages
    {
        if ($language !== null) {
            TestApplication::replaceService(Languages::class, new Languages(['available' => ['en', 'it', 'fr'], 'default' => 'en', 'current' => $language]));
        }

        $app = App::instance();

        return new Pages(
            'pages',
            $pages->path(),
            $app->config(),
            $app->languages(),
            $app->templates(),
            $app->schemes(),
            $app->getService(PageCollectionFactory::class),
            $app->getService(PaginationFactory::class),
            $app->getService(PageStatuses::class),
            $app->events(),
            $this->cache,
        );
    }
}
