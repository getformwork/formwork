<?php

namespace Formwork\Tests;

use Formwork\App;
use Formwork\Content\ContentTypes;
use Formwork\Http\Request;
use Formwork\Pages\Pages;
use Formwork\Router\UriGenerator;
use Formwork\Services\Container;
use Formwork\Site;
use ReflectionProperty;

final class TestApplication
{
    /**
     * Services replaced by the current test
     *
     * @var array<class-string, object>
     */
    private static array $replacedServices = [];

    /**
     * Load the application of the tests, created by the bootstrap over a temporary installation
     */
    public static function boot(): void
    {
        App::instance()->load();
    }

    /**
     * Replace a service already resolved until the end of the current test
     *
     * @param class-string $name
     */
    public static function replaceService(string $name, object $service): void
    {
        self::$replacedServices[$name] ??= App::instance()->getService($name);
        self::setService($name, $service);
    }

    /**
     * Replace the pages of the application until the end of the current test
     */
    public static function replacePages(Pages $pages): void
    {
        self::replaceService(Pages::class, $pages);
        self::replaceService(ContentTypes::class, App::instance()->getService(Container::class)->build(ContentTypes::class));

        App::instance()->contentTypes()->add('pages', static fn(): Pages => $pages);
    }

    /**
     * Replace the request of the application until the end of the current test
     */
    public static function replaceRequest(Request $request): void
    {
        // The original generator must be resolved before the request is replaced, as it uses it
        self::replaceService(UriGenerator::class, new UriGenerator($request, App::instance()->router()));
        self::replaceService(Request::class, $request);
    }

    /**
     * Unset the current page, as at the beginning of a request
     */
    public static function resetCurrentPage(): void
    {
        if (App::instance()->hasService(Site::class)) {
            new ReflectionProperty(Site::class, 'currentPage')->setValue(App::instance()->site(), null);
        }
    }

    /**
     * Undo the changes made by a test to the application, which is shared by all of them
     */
    public static function restore(): void
    {
        foreach (self::$replacedServices as $name => $service) {
            self::setService($name, $service);
        }

        self::$replacedServices = [];
        self::resetCurrentPage();
    }

    /**
     * @param class-string $name
     */
    private static function setService(string $name, object $service): void
    {
        $container = App::instance()->getService(Container::class);
        $reflectionProperty = new ReflectionProperty(Container::class, 'resolved');
        $reflectionProperty->setValue($container, [...$reflectionProperty->getValue($container), $name => $service]);
    }
}
