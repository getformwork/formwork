<?php

namespace Formwork\Tests\Unit\Panel\Views;

use DOMDocument;
use DOMXPath;
use Formwork\Cms\App;
use Formwork\Panel\Navigation\NavigationItemCollection;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Users\Permissions;
use Formwork\View\View;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Renders the navigation partials of the panel
 */
#[CoversNothing]
final class NavigationViewsTest extends TestCase
{
    #[DataProvider('partialProvider')]
    public function testOnlyAvailableItemsAreRendered(string $partial): void
    {
        $xPath = $this->render($partial, [
            'first'  => ['label' => 'First', 'uri' => '/first/'],
            'second' => ['label' => 'Second', 'uri' => '/second/', 'visible' => false],
            'third'  => ['label' => 'Third', 'uri' => '/third/', 'permissions' => 'panel.foo'],
            'fourth' => ['label' => 'Fourth', 'uri' => '/fourth/', 'permissions' => 'panel.bar'],
        ]);

        $hrefs = [];

        foreach ($xPath->query('//a/@href') ?: [] as $node) {
            $hrefs[] = $node->nodeValue;
        }

        $this->assertSame(['/panel/first/', '/panel/third/'], $hrefs);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function partialProvider(): iterable
    {
        yield 'sidebar' => ['sidebar'];
        yield 'tabs' => ['tabs'];
    }

    /**
     * Render the given navigation items with a partial, for a user having only the `panel.foo` permission
     *
     * @param array<string, array<string, mixed>> $items
     */
    private function render(string $partial, array $items): DOMXPath
    {
        $user = new class {
            public function permissions(): Permissions
            {
                return new Permissions(['panel.foo' => true, 'panel.bar' => false]);
            }
        };

        $panel = new class ($user) {
            public function __construct(private object $user) {}

            public function user(): object
            {
                return $this->user;
            }

            public function uri(string $route): string
            {
                return '/panel' . $route;
            }
        };

        $app = App::instance();

        $view = new View("@panel._navigation.{$partial}", ['panel' => $panel, 'items' => NavigationItemCollection::fromArray($items), 'location' => null, 'current' => null], ['panel' => TestInstallation::rootPath() . '/panel/views'], [
            ...(require TestInstallation::systemPath() . '/config/views/methods.php')($app),
            'icon' => static fn(string $icon): string => '',
        ]);

        $domDocument = new DOMDocument();
        $domDocument->loadHTML('<!DOCTYPE html><html><body>' . $view->render() . '</body></html>', LIBXML_NOERROR);

        return new DOMXPath($domDocument);
    }
}
