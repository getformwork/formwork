<?php

namespace Formwork\Tests\Unit\Content;

use ArrayObject;
use Formwork\App;
use Formwork\Content\ContentTypes;
use Formwork\Fields\Dynamic\DynamicFieldValue;
use Formwork\Interpolator\Interpolator;
use Formwork\Pages\Pages;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Content\Fixtures\CountingContentType;
use Formwork\Tests\UsesApplication;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use UnexpectedValueException;

#[CoversClass(ContentTypes::class)]
#[UsesApplication]
final class ContentTypesTest extends TestCase
{
    public function testPagesAreAvailableFromTheSite(): void
    {
        $app = App::instance();
        $pages = $app->site()->content('pages');

        $this->assertSame($pages, $app->site()->pages());
        $this->assertInstanceOf(Pages::class, $pages);
        $this->assertSame($pages, $app->contentTypes()->get('pages'));
        $this->assertSame($pages, $app->getService(Pages::class));
        $this->assertSame($app->config()->getString('system.pages.path') . '/', $pages->path());
        $this->assertSame($pages->all()->count(), $pages->count());
    }

    public function testContentIsAvailableInDynamicValues(): void
    {
        $app = App::instance();
        $app->schemes();
        $vars = ['page' => $app->site()->content('pages')->find('/blog/first/'), ...(DynamicFieldValue::$varsLoader)()];

        $this->assertSame($app->site()->content('pages'), Interpolator::interpolate('site.pages', $vars));
        $this->assertSame($app->site()->content('pages'), Interpolator::interpolate("site.content('pages')", $vars));
        $this->assertSame($app->site()->content('pages')->topLevel()->keys(), Interpolator::interpolate('site.pages.topLevel.keys', $vars));
        $this->assertSame(['/blog/first/', '/blog/second/', '/blog/third/'], Interpolator::interpolate("site.pages.where('parent', '/blog/').get.keys", $vars));
        $this->assertNotContains('/blog/first/', Interpolator::interpolate("site.pages.where('allowsChildren', true).get.withoutPageAndDescendants(page).keys", $vars));
        $this->assertSame($app->site()->users()->availableRoles(), Interpolator::interpolate('site.users.availableRoles', $vars));
    }

    public function testContentTypesAreCreatedOnceWhenRequested(): void
    {
        $container = new Container();
        $container->define(ArrayObject::class, new ArrayObject(['a' => ['n' => 1]]));
        $created = new ArrayObject();

        $contentTypes = new ContentTypes($container, App::instance()->schemes());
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

    public function testContentTypesCannotBeIterated(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The content type "pages" cannot be iterated');

        iterator_to_array(App::instance()->site()->pages());
    }

    public function testMissingContentTypesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Content type "missing" does not exist');

        App::instance()->site()->content('missing');
    }

    public function testOtherObjectsAreRejected(): void
    {
        $contentTypes = new ContentTypes(new Container(), App::instance()->schemes());
        $contentTypes->add('test', static fn(): stdClass => new stdClass());

        $this->expectException(UnexpectedValueException::class);
        $contentTypes->get('test');
    }
}
