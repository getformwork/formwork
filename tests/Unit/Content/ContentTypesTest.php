<?php

namespace Formwork\Tests\Unit\Content;

use ArrayObject;
use Formwork\App;
use Formwork\Content\ContentTypes;
use Formwork\Pages\PageContentType;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Content\Fixtures\CountingContentType;
use Formwork\Tests\UsesApplication;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use UnexpectedValueException;

#[CoversClass(ContentTypes::class)]
#[UsesApplication]
final class ContentTypesTest extends TestCase
{
    public function testPagesAreAvailableFromTheApplication(): void
    {
        $app = App::instance();
        $pages = $app->content('pages');

        $this->assertInstanceOf(PageContentType::class, $pages);
        $this->assertSame($pages, $app->contentTypes()->get('pages'));
        $this->assertSame($pages, $app->site()->pageContentType());
        $this->assertSame($app->site()->findPage('/blog/'), $pages->find('/blog/'));
        $this->assertSame($app->site()->descendants()->count(), $pages->count());
    }

    public function testContentTypesAreCreatedOnceWhenRequested(): void
    {
        $container = new Container();
        $container->define(ArrayObject::class, new ArrayObject(['a' => ['n' => 1]]));
        $created = new ArrayObject();

        $contentTypes = new ContentTypes($container);
        $contentTypes->add('test', static function (ArrayObject $data) use ($created): CountingContentType {
            $created->append(true);
            return new CountingContentType($data->getArrayCopy());
        });

        $this->assertTrue($contentTypes->has('test'));
        $this->assertCount(0, $created);
        $this->assertSame(1, $contentTypes->get('test')->count());
        $this->assertSame($contentTypes->get('test'), $contentTypes->get('test'));
        $this->assertCount(1, $created);

        $other = new CountingContentType([]);
        $contentTypes->add('test', static fn(): CountingContentType => $other);
        $this->assertSame($other, $contentTypes->get('test'));
    }

    public function testMissingContentTypesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Content type "missing" does not exist');

        App::instance()->content('missing');
    }

    public function testOtherObjectsAreRejected(): void
    {
        $contentTypes = new ContentTypes(new Container());
        $contentTypes->add('test', static fn(): stdClass => new stdClass());

        $this->expectException(UnexpectedValueException::class);
        $contentTypes->get('test');
    }
}
