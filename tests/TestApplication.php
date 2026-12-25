<?php

namespace Formwork\Tests;

use Formwork\App;
use Formwork\Content\ContentTypes;
use Formwork\Pages\PageContentType;
use Formwork\Services\Container;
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
    public static function replacePages(PageContentType $pageContentType): void
    {
        self::replaceService(PageContentType::class, $pageContentType);
        self::replaceService(ContentTypes::class, new ContentTypes(App::instance()->getService(Container::class)));

        App::instance()->contentTypes()->add('pages', static fn(): PageContentType => $pageContentType);
    }

    /**
     * Unset the current page, as at the beginning of a request
     */
    public static function resetCurrentPage(): void
    {
        new ReflectionProperty(App::class, 'current')->setValue(App::instance(), null);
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
