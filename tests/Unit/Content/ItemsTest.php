<?php

namespace Formwork\Tests\Unit\Content;

use Formwork\App;
use Formwork\Cache\ArrayCache;
use Formwork\Config\Config;
use Formwork\Content\ContentTypes;
use Formwork\Content\Item;
use Formwork\Content\ItemCollection;
use Formwork\Content\Items;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Values\DateValue;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Templates\TemplateFactory;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(Item::class)]
#[CoversClass(ItemCollection::class)]
#[CoversClass(Items::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class ItemsTest extends TestCase
{
    private const string SCHEME = <<<'YAML'
        title: Events

        options:
            sort: { date: desc }

        fields:
            title: { type: text, required: true }
            date: { type: date }
            place: { type: text, default: Rome }
            poster: { type: image }
        YAML;

    private string $path;

    private Schemes $schemes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = TESTS_TMP_PATH . '/content/events';
        $this->schemes = App::instance()->getService(Container::class)->build(Schemes::class);

        FileSystem::createDirectory($this->path, recursive: true);
        FileSystem::write($this->path . '/concert.yaml', "title: Concert\ndate: 2026-12-24\n");
        FileSystem::write($this->path . '/party.yaml', "title: Party\ndate: '2026-12-31'\nplace: Milan\n");
        FileSystem::write($this->path . '/2025.yaml', "title: Edition 2025\ndate: '2025-01-10'\n");
    }

    public function testItemsAreFoundById(): void
    {
        $events = $this->events();
        $event = $events->find('concert');

        $this->assertInstanceOf(Item::class, $event);
        $this->assertSame($event, $events->find('concert'));
        $this->assertSame('concert', $event->id());
        $this->assertSame('Concert', $event->get('title'));
        $this->assertSame('Rome', $event->get('place'));
        $this->assertInstanceOf(DateValue::class, $event->get('date'));
        $this->assertSame('2026-12-24', $event->get('date')->format());

        $this->assertNull($events->find('missing'));
        $this->assertNull($events->find('../events/concert'));
    }

    public function testItemsAreSortedAsDefinedByTheScheme(): void
    {
        $events = $this->events();

        $this->assertSame(['party', 'concert', '2025'], $events->query()->ids()->toArray());
        $this->assertSame(['Party', 'Concert', 'Edition 2025'], array_values($events->all()->everyItem()->get('title')->toArray()));
        $this->assertSame(['concert', '2025', 'party'], $events->query()->sortBy('title')->ids()->toArray());
        $this->assertSame(3, $events->count());

        $this->assertSame(['2025', 'concert', 'party'], $this->events('fields: {}')->query()->ids()->toArray());
    }

    public function testInvalidDirectionsAreReported(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid option "sort.date" in the scheme "content.events"');

        $this->events("options: { sort: { date: down } }\nfields: {}")->all();
    }

    public function testQueriesCompareTheValuesAsTheirFields(): void
    {
        $events = $this->events();

        // Dates without quotes are read as numbers
        $this->assertSame(['party', 'concert'], $events->where('date', '>=', '2026-01-01')->ids()->toArray());
        $this->assertSame(['concert', '2025'], $events->where('place', 'Rome')->ids()->toArray());
        $this->assertSame('2025', $events->where('id', '2025')->first()?->id());
    }

    public function testResultsAreCachedUntilTheFilesOrTheSchemeChange(): void
    {
        $cache = new ArrayCache();

        foreach (FileSystem::listFiles($this->path) as $file) {
            touch("{$this->path}/{$file}", time() - 100);
        }

        sleep(1);

        $this->assertSame(['concert', '2025'], $this->events(cache: $cache)->where('place', 'Rome')->ids()->toArray());
        $this->assertCount(1, $cache);
        $this->assertSame(['concert', '2025'], $this->events(cache: $cache)->where('place', 'Rome')->ids()->toArray());
        $this->assertCount(1, $cache);

        $scheme = str_replace('Rome', 'Naples', self::SCHEME);
        $this->assertSame([], $this->events($scheme, $cache)->where('place', 'Rome')->ids()->toArray());

        $this->events(cache: $cache)->find('party')?->delete();
        $this->events(cache: $cache)->create(['title' => 'New', 'date' => '2027-01-01'])->save();
        $this->assertSame(['new', 'concert', '2025'], $this->events(cache: $cache)->where('place', 'Rome')->ids()->toArray());
    }

    #[DataProvider('formatProvider')]
    public function testItemsAreSavedAndDeleted(string $format, string $content): void
    {
        $events = $this->events(str_replace('sort:', "store: {$format}\n    sort:", self::SCHEME));

        $event = $events->create(['title' => 'New Year’s concert', 'date' => '2027-01-01']);
        $this->assertNull($event->id());

        $event->save();
        $this->assertSame('new-year-s-concert', $event->id());
        $this->assertSame($event, $events->find('new-year-s-concert'));
        $this->assertSame($content, FileSystem::read("{$this->path}/new-year-s-concert.{$format}"));

        $event->set('place', 'Turin');
        $event->save();
        $this->assertSame('Turin', $this->events(str_replace('sort:', "store: {$format}\n    sort:", self::SCHEME))->find('new-year-s-concert')?->get('place'));

        // Another item can have the same title
        $other = $events->create(['title' => 'New Year’s concert']);
        $other->save();
        $this->assertSame('new-year-s-concert-2', $other->id());

        $event->delete();
        $this->assertNull($events->find('new-year-s-concert'));
        $this->assertFileDoesNotExist("{$this->path}/new-year-s-concert.{$format}");
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function formatProvider(): iterable
    {
        yield 'YAML' => ['yaml', "title: 'New Year’s concert'\ndate: '2027-01-01 00:00:00'\n"];
        yield 'JSON' => ['json', "{\n    \"title\": \"New Year’s concert\",\n    \"date\": \"2027-01-01 00:00:00\"\n}\n"];
    }

    public function testOtherFormatsAreRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid option "store" in the scheme "content.events"');

        $this->events('options: { store: csv }');
    }

    public function testInvalidItemsAreNotSaved(): void
    {
        $events = $this->events();

        $this->captureException(ValidationException::class, fn() => $events->create(['date' => '2027-01-01'], 'untitled')->save());
        $this->captureException(InvalidValueException::class, fn() => $events->create(['title' => 'Other'], 'Concert')->save());
        $this->captureException(LogicException::class, fn() => $this->events('fields: {}')->create()->save());
        $this->captureException(LogicException::class, fn() => $events->create(['title' => 'Never saved'])->delete());

        $this->assertSame(['2025.yaml', 'concert.yaml', 'party.yaml'], $this->fileNames());
        $this->assertSame('Concert', $this->events()->find('concert')?->get('title'));
    }

    public function testItemsUseTheFilesOfTheSite(): void
    {
        $site = App::instance()->site();

        $this->assertSame($site->files(), $this->events()->find('concert')?->files());
    }

    public function testTheContentTypesDefinedByASchemeAreAvailable(): void
    {
        $this->events();

        $container = new Container();
        $container->define(Config::class, new Config(['system' => ['content' => ['path' => '/other-content']]], resolved: true));
        $container->define(Schemes::class, $this->schemes);
        $container->define(TemplateFactory::class, App::instance()->getService(TemplateFactory::class));
        $container->define('cache.queries', new ArrayCache());

        $contentTypes = new ContentTypes($container, $this->schemes);

        $this->assertSame(['events'], $contentTypes->names());
        $this->assertTrue($contentTypes->has('events'));

        $events = $contentTypes->get('events');
        $this->assertInstanceOf(Items::class, $events);
        $this->assertSame($events, $contentTypes->get('events'));
        $this->assertSame('/other-content/events', $events->path());
        $this->assertSame(0, $events->count());
    }

    /**
     * @return list<string>
     */
    private function fileNames(): array
    {
        $files = iterator_to_array(FileSystem::listFiles($this->path), false);
        sort($files);
        return $files;
    }

    private function events(string $scheme = self::SCHEME, ?ArrayCache $cache = null): Items
    {
        FileSystem::write(TESTS_TMP_PATH . '/events.yaml', $scheme);
        $this->schemes->load('content.events', TESTS_TMP_PATH . '/events.yaml');

        $config = App::instance()->config();

        return new Items(
            'events',
            new Config(['system' => ['content' => ['path' => TESTS_TMP_PATH . '/content'], 'date' => $config->get('system.date')]], resolved: true),
            $this->schemes,
            App::instance()->getService(TemplateFactory::class),
            $cache,
        );
    }
}
