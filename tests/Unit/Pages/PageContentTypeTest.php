<?php

namespace Formwork\Tests\Unit\Pages;

use ArrayObject;
use Formwork\App;
use Formwork\Cache\ArrayCache;
use Formwork\Fields\Types\CheckboxField;
use Formwork\Fields\Types\DateField;
use Formwork\Languages\Languages;
use Formwork\Pages\Events\PageLoadedEvent;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PageContentType;
use Formwork\Pages\PageFactory;
use Formwork\Site;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(PageContentType::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PageContentTypeTest extends TestCase
{
    use BuildsPageSites;

    private ArrayCache $cache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cache = new ArrayCache();
    }

    public function testItemsAreTheSameOfTheSitePages(): void
    {
        $site = $this->siteFromFiles([
            '1-about/default.md'               => "---\ntitle: About\n---\nText",
            '10-last/default.md'               => "---\ntitle: Last\n---\n",
            '2-blog/default.md'                => "---\ntitle: Blog\nseo.title: Nested\n---\n",
            '2-blog/20240101-Hello/default.md' => "---\ntitle: Hello\n---\n",
            '2-blog/20240101-Hello/image.jpg'  => '',
            '2-blog/other/missing-template.md' => "---\ntitle: Other\n---\n",
            'folder/child/default.en.md'       => "---\ntitle: Child\n---\n",
            'folder/child/default.it.md'       => "---\ntitle: Figlio\n---\n",
            'invalid/default.md'               => 'No frontmatter',
            '_draft/default.md'                => "---\ntitle: Draft\n---\n",
            '.hidden/default.md'               => "---\ntitle: Hidden\n---\n",
        ]);

        $expected = [];
        foreach ($site->retrievePages((string) $site->contentPath(), recursive: true) as $page) {
            $this->assertInstanceOf(Page::class, $page);
            $expected[(string) $page->route()] = $this->describePage($page);
        }

        $actual = [];
        $fields = ['relativePath', 'route', 'slug', 'num', 'template', 'language', 'lastModifiedTime', 'content', 'title'];

        foreach ($this->contentType($site)->query()->select(...$fields)->toArray() as $id => $values) {
            $actual[$id] = array_values($values);
        }

        $this->assertCount(6, $expected);
        $this->assertSame($expected, $actual);
    }

    public function testPagesCanBeQueried(): void
    {
        $site = $this->siteFromFixture();
        $contentType = $this->contentType($site);

        $this->assertSame($site->descendants()->count(), $contentType->count());
        $this->assertSame(['/blog/hello-world/'], $site->pageContentType()->where('parent', '/blog/')->get()->keys());
        $this->assertSame(['/blog/hello-world/'], $contentType->where('parent', '/blog/')->get()->keys());

        touch($site->contentPath() . 'parent/child/page.md', time() + 100);
        $this->assertSame('/parent/child/', $site->pageContentType()->query()->sortBy('lastModifiedTime', SORT_DESC)->get()->keys()[0]);
    }

    public function testCollectionsContainThePagesOfTheSite(): void
    {
        $site = $this->siteFromFixture();
        $page = $site->findPage('/blog/hello-world/');

        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame($page, $site->descendants()->get('/blog/hello-world/'));
        $this->assertSame($page, $site->pageContentType()->where('route', '/blog/hello-world/')->first());
        $this->assertSame(
            $site->retrievePages((string) $site->contentPath(), recursive: true)->toArray(),
            $site->descendants()->toArray(),
        );
    }

    public function testValuesAreTheOnesOfThePages(): void
    {
        $site = $this->siteFromFiles([
            '1-a/page.md'          => "---\ntitle: A\nlisted: null\n---\n",
            'b/blog.md'            => "---\ntitle: B\npublished: false\nmetadata:\n    author: Me\n---\n",
            'b/20260101-c/post.md' => "---\ntitle: C\nlisted: false\n---\n",
        ]);
        $contentType = $this->contentType($site);
        $rawValue = new ReflectionMethod(Page::class, 'rawValue');

        foreach ($contentType->items(null) as $route => $item) {
            $page = $this->pageAt($site, $route);

            foreach (['published', 'publishDate', 'routable', 'listed', 'cacheable', 'metadata', 'responseStatus', 'summary', 'postsPerPage'] as $key) {
                $this->assertSame($rawValue->invoke($page, $key), $item[$key] ?? null, "{$route} {$key}");
            }

        }

        $this->assertSame(['/a/', '/b/c/'], $contentType->where('published', true)->get()->keys());
        $this->assertSame(['/b/'], $contentType->where('listed', true)->get()->keys());
        $this->assertSame(['/a/', '/b/'], $contentType->where('allowsChildren', true)->get()->keys());
        $this->assertSame(['/b/'], $contentType->where('postsPerPage', 5)->get()->keys());
    }

    public function testMethodsOfThePagesAreAskedOnlyWhenNeeded(): void
    {
        $site = $this->siteFromFiles([
            'a/page.md'   => "---\ntitle: A\n---\n",
            'a/b/page.md' => "---\ntitle: B\n---\n",
            'c/page.md'   => "---\ntitle: C\npublished: false\n---\n",
        ]);
        $loaded = new ArrayObject();
        App::instance()->events()->on('pageLoaded', static function (PageLoadedEvent $event) use ($loaded): void {
            $loaded->append($event->page()->route());
        });
        $contentType = $this->contentType($site);

        $this->assertSame(['/a/', '/a/b/'], $contentType->where('published', true)->ids()->toArray());
        $this->assertCount(0, $loaded);

        $this->assertSame(['/a/b/'], $contentType->where('parent', '/a/')->where('isPublished', true)->ids()->toArray());
        // Pages are created along with their parent
        $this->assertSame(['/a/', '/a/b/'], $loaded->getArrayCopy());
    }

    public function testChangesNotSavedYetAreIgnored(): void
    {
        $site = $this->siteFromFiles(['a/page.md' => "---\ntitle: A\n---\n"]);
        $site->pageContentType()->find('/a/')?->set('published', false);

        $this->assertSame(['/a/'], $site->pageContentType()->where('isPublished', true)->withoutCache()->ids()->toArray());
        $this->assertSame(['/a/' => ['isPublished' => true]], $site->pageContentType()->query()->withoutCache()->select('isPublished')->toArray());
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideDateConditions')]
    public function testDatesAreComparedInAnyFormat(array $expected, string $operator, int|string|null $value): void
    {
        $contentType = $this->contentType($this->siteFromFiles([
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
        $contentType = $this->contentType($this->siteFromFiles([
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

    public function testStatusChangesWithTime(): void
    {
        $date = static fn(int $time): string => date('Y-m-d h:i A', $time);
        $now = time();
        $site = $this->siteFromFiles([
            'a/page.md' => "---\ntitle: A\n---\n",
            'b/page.md' => "---\ntitle: B\npublished: false\npublishDate: {$now}\n---\n",
            'c/page.md' => "---\ntitle: C\npublishDate: '{$date($now - 3600)}'\nunpublishDate: '{$date($now + 7200)}'\n---\n",
            'd/page.md' => "---\ntitle: D\nunpublishDate: '{$date($now - 3600)}'\n---\n",
            'e/page.md' => "---\ntitle: E\npublishDate: wrong\n---\n",
            'f/page.md' => sprintf("---\ntitle: F\npublishDate: %d\n---\n", $now + 2),
        ]);
        sleep(1);

        $contentType = $this->contentType($site);
        $query = $contentType->where('isPublished', true);

        $this->assertSame(['/a/', '/c/'], $query->ids()->toArray());
        $this->assertSame(['/a/', '/c/'], $site->descendants()->published()->keys());
        $this->assertCount(1, $this->cache);
        $this->assertSame($now + 2, $contentType->expiration(['title', 'isPublished']));
        $this->assertNull($contentType->expiration(['title', 'published']));

        // The cached result and the items already read expire even if the files are the same
        sleep(3);
        $this->assertSame(['/a/', '/c/', '/f/'], $query->ids()->toArray());
        $this->assertSame(['/a/', '/c/', '/f/'], $this->siteFromPath((string) $site->contentPath())->descendants()->published()->keys());
    }

    public function testCachedResultsDependOnTheSchemesOnlyForTheUsedFields(): void
    {
        $contentType = $this->contentType($this->siteFromFiles(['a/page.md' => "---\ntitle: A\n---\n"]));

        $this->assertSame(['path'], array_keys($contentType->context(['route', 'num'])));
        $this->assertSame(['path', 'language'], array_keys($contentType->context(['template', 'lastModifiedTime'])));

        $context = $contentType->context(['allowsChildren']);
        $this->assertSame(['children' => false], $context['templates']['post']);
        $this->assertSame(['children' => null], $context['templates']['page']);

        $context = $contentType->context(['isPublished', 'title']);
        $this->assertSame(['title', 'published', 'publishDate', 'unpublishDate'], array_keys($context['templates']['page']));
        $this->assertSame([CheckboxField::class, true], $context['templates']['page']['published']);
        $this->assertSame([DateField::class, null], $context['templates']['page']['publishDate']);
    }

    public function testPagesUnderAnotherOneAreFoundWithoutReadingTheOthers(): void
    {
        $site = $this->siteFromFiles([
            '1-a/default.md'       => "---\ntitle: T\n---\n",
            '1-a/10-x/default.md'  => "---\ntitle: T\n---\n",
            '1-a/9-y/default.md'   => "---\ntitle: T\n---\n",
            '1-a/9-y/z/default.md' => "---\ntitle: T\n---\n",
            'b/default.md'         => "---\ntitle: T\n---\n",
        ]);
        $contentType = $this->contentType($site);

        $this->assertSame(['/a/y/', '/a/x/'], $contentType->under('/1-a/')->keys());
        $this->assertSame(['/a/y/', '/a/y/z/', '/a/x/'], $contentType->under('/1-a/', recursive: true)->keys());
        $this->assertSame(['/a/', '/b/'], $contentType->under('/')->keys());
        $this->assertSame([], $contentType->under('/x/')->keys());
        $this->assertSame(['/a/', '/a/y/', '/a/y/z/', '/a/x/', '/b/'], $contentType->all()->keys());
        $this->assertCount(0, $this->cache);

        // Queries give the same pages
        $this->assertSame(['/a/y/', '/a/x/'], $contentType->where('parent', '/a/')->get()->keys());
        $this->assertSame(['/a/y/', '/a/y/z/', '/a/x/'], $contentType->where('parent', 'starts with', '/a/')->get()->keys());
        $this->assertSame($contentType->all()->keys(), $contentType->query()->get()->keys());
    }

    public function testPagesAreFoundByRoute(): void
    {
        $site = $this->siteFromFiles([
            '1-a/default.md'   => "---\ntitle: A\n---\n",
            '1-a/b/default.md' => "---\ntitle: B\n---\n",
            '_c/default.md'    => "---\ntitle: C\n---\n",
        ]);
        $path = (string) $site->contentPath();
        $find = fn(string $route): ?string => $this->contentType($site)->find($route)?->relativePath();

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
        $site = $this->siteFromFiles([
            '1-a/default.md'   => "---\ntitle: A\n---\n",
            '1-a/b/default.md' => "---\ntitle: B\n---\n",
        ]);
        $path = (string) $site->contentPath();
        $contentType = $this->contentType($site);

        $page = $contentType->find('/a/');
        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame($page, $contentType->find('/a/'));
        $this->assertSame($page, $contentType->at('/1-a/'));
        $this->assertSame($page, $contentType->all()->first());

        rename($path . '1-a', $path . '2-a');
        $this->assertSame(['/2-a/', '/2-a/b/'], array_map(
            static fn(string $route): ?string => $contentType->find($route)?->relativePath(),
            ['/a/', '/a/b/'],
        ));
    }

    public function testPagesMovedBySavingThemLeaveTheirPath(): void
    {
        $site = $this->siteFromFiles([
            'a/default.md'     => "---\ntitle: A\n---\n",
            'index/default.md' => "---\ntitle: Index\n---\n",
            'error/default.md' => "---\ntitle: Error\n---\n",
        ]);
        $page = $this->pageAt($site, '/a/');

        $page->set('slug', 'b');
        $page->save();

        $this->assertNotSame($page, $site->retrievePage($site->contentPath() . 'a'));
        $this->assertNull($site->findPage('/a/'));
        $this->assertSame('A', $this->pageAt($site, '/b/')->title());
    }

    public function testPagesInAnotherLanguageTakeThePlaceOfTheCurrentOnes(): void
    {
        $site = $this->siteFromFiles([
            'a/default.en.md' => "---\ntitle: Hello\n---\n",
            'a/default.it.md' => "---\ntitle: Ciao\n---\n",
        ]);
        $contentType = $this->contentType($site, 'en');

        $this->assertSame('Hello', $contentType->find('/a/')?->title());
        $page = $contentType->at('/a/', 'it');
        $this->assertSame('Ciao', $page->title());
        $this->assertSame($page, $contentType->find('/a/'));
        $this->assertSame($page, $contentType->at('/a/', 'it'));
    }

    public function testQueriesCanBeIterated(): void
    {
        $site = $this->siteFromFixture();
        $query = $site->pageContentType()->where('parent', '/blog/');

        foreach ($query as $route => $page) {
            $this->assertSame($site->findPage($route), $page);
        }

        $this->assertSame(['/blog/hello-world/'], array_keys(iterator_to_array($query)));
    }

    public function testCachedResultsAreUpdatedWhenFilesAreEditedInPlace(): void
    {
        $site = $this->siteFromFiles([
            'a/default.md' => "---\ntitle: One\n---\n",
            'b/default.md' => "---\ntitle: Two\n---\n",
        ]);
        $query = $this->contentType($site)->where('title', 'One');

        sleep(1);
        $this->assertCount(1, $query);
        $this->assertCount(1, $this->cache);

        file_put_contents($site->contentPath() . 'b/default.md', "---\ntitle: One\n---\n");
        $this->assertCount(2, $query);

        sleep(1);
        $this->assertCount(2, $query);
        rename($site->contentPath() . 'b', $site->contentPath() . '_b');
        $this->assertCount(1, $query);
    }

    public function testChangesAreDetectedByTheSameContentType(): void
    {
        $site = $this->siteFromFiles([
            'a/default.md'   => "---\ntitle: A\n---\n",
            'a/b/default.md' => "---\ntitle: B\n---\n",
        ]);
        $path = $site->contentPath() . 'a/';
        $contentType = $this->contentType($site);
        $titles = fn(): array => array_column($contentType->query()->select('title')->toArray(), 'title');

        $changes = [
            [fn() => null, ['A', 'B']],
            [fn() => [file_put_contents($path . 'b/default.md', "---\ntitle: X\n---\n"), mkdir($path . 'c')], ['A', 'X']],
            [
                fn() => [file_put_contents($path . 'c/default.md', "---\ntitle: C\n---\n"), rename($path . 'b', $path . 'd')],
                ['A', 'C', 'X'],
            ],
            [fn() => unlink($path . 'c/default.md'), ['A', 'X']],
        ];

        foreach ($changes as [$change, $expected]) {
            $change();
            // Right after the change
            $this->assertSame($expected, $titles());
            // When everything is kept in memory
            usleep(1050000);
            $this->assertSame($expected, $titles());
            $this->assertSame($expected, $titles());
        }
    }

    public function testResultsAreCachedByLanguageOnlyIfTheyDependOnIt(): void
    {
        $site = $this->siteFromFiles([
            'a/default.en.md' => "---\ntitle: Hello\n---\n",
            'a/default.it.md' => "---\ntitle: Ciao\n---\n",
        ]);
        sleep(1);

        foreach (['en' => 0, 'it' => 1, 'fr' => 0] as $language => $count) {
            $this->assertCount($count, $this->contentType($site, $language)->where('title', 'Ciao'));
        }

        $this->assertCount(3, $this->cache);
        $this->cache->clear();

        foreach (['en', 'it', 'fr'] as $language) {
            $contentType = $this->contentType($site, $language);
            $this->assertSame(1, $contentType->count());
            $this->assertSame(['/a/'], $contentType->where('parent', '/')->sortBy('num')->ids()->toArray());
            $this->assertSame(['/a/'], $contentType->all()->keys());
        }

        $this->assertCount(2, $this->cache);
    }

    public function testTheContentTypeFollowsTheLanguageOfTheSite(): void
    {
        $site = $this->siteFromFiles([
            'a/default.en.md' => "---\ntitle: Hello\n---\n",
            'a/default.it.md' => "---\ntitle: Ciao\n---\n",
        ]);

        foreach (['en' => 'Hello', 'it' => 'Ciao'] as $language => $title) {
            $this->setLanguage($site, $language);
            $this->assertCount(1, $site->pageContentType()->where('title', $title));
            $this->assertSame($site->pageContentType(), $site->pageContentType());
        }
    }

    public function testPagesOutsideTheSiteAreNotFound(): void
    {
        $contentType = $this->contentType($this->siteFromFiles([
            'a/default.md'       => "---\ntitle: A\n---\n",
            '.hidden/default.md' => "---\ntitle: H\n---\n",
        ]));

        foreach (['', '/', '/.hidden/', '/1-a/', '/A/', '/a/../a/', '/./a/', '/../', "/a\0/", '/x/'] as $id) {
            $this->assertNull($contentType->find($id), $id);
        }

        $this->assertSame(1, $contentType->count());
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

    private function contentType(Site $site, ?string $language = null): PageContentType
    {
        if ($language !== null) {
            $this->setLanguage($site, $language);
        }

        $app = App::instance();

        return new PageContentType(
            'pages',
            $site,
            $app->config(),
            $app->getService(PageFactory::class),
            $app->getService(PageCollectionFactory::class),
            $this->cache,
        );
    }

    private function setLanguage(Site $site, string $language): void
    {
        $languages = new Languages(['available' => ['en', 'it', 'fr'], 'default' => 'en', 'current' => $language]);

        new ReflectionProperty(Site::class, 'languages')->setValue($site, $languages);
    }
}
