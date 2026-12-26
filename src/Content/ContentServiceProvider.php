<?php

namespace Formwork\Content;

use Formwork\App;
use Formwork\Cache\CacheManager;
use Formwork\Config\Config;
use Formwork\Fields\Dynamic\DynamicFieldValue;
use Formwork\Fields\Dynamic\DynamicFieldVars;
use Formwork\Fields\FieldFactory;
use Formwork\Fields\FieldTypes;
use Formwork\Languages\Languages;
use Formwork\Languages\LanguagesFactory;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PageFactory;
use Formwork\Pages\PageFrontmatter;
use Formwork\Pages\Pages;
use Formwork\Pages\PagesCache;
use Formwork\Pages\PageStatuses;
use Formwork\Pages\PaginationFactory;
use Formwork\Schemes\SchemeFactory;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Services\ServiceProviderInterface;
use Formwork\Site;
use Formwork\Templates\TemplateFactory;
use Formwork\Templates\Templates;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use RuntimeException;

/**
 * Registers the services of pages, users and other content types
 *
 * @since 3.0.0
 */
final class ContentServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->define(SchemeFactory::class);

        $container->define(FieldTypes::class);

        $container->define(FieldFactory::class);

        $container->define(DynamicFieldVars::class)
            ->parameter('loaders', static fn(Config $config) => [require $config->getString('system.fields.dynamic.vars.file')]);

        $container->define(Schemes::class)
            ->onResolved($this->loadSchemes(...));

        $container->define(PageFactory::class);

        $container->define(PaginationFactory::class);

        $container->define(PageCollectionFactory::class);

        $container->define(PageStatuses::class);

        $container->define(PageFrontmatter::class);

        $container->define(PagesCache::class);

        $container->define(LanguagesFactory::class);

        $container->define(Languages::class, $this->languages(...));

        $container->define(Site::class)
            ->parameter('data', static fn(Config $config) => $config->getArray('site'));

        $container->define(ContentTypes::class)
            ->onResolved(static fn(ContentTypes $contentTypes) => $contentTypes->add('pages', static fn(Pages $pages): Pages => $pages));

        $container->define(Pages::class)
            ->parameter('name', 'pages')
            ->parameter('path', $this->pagesPath(...))
            ->parameter('cache', static fn(CacheManager $cacheManager) => $cacheManager->get('queries'));

        $container->define(TemplateFactory::class);

        $container->define(Templates::class, $this->templates(...));
    }

    public function boot(App $app): void {}

    /**
     * Get the path of the pages, checking that they are not still in the folder used before Formwork 3.0
     *
     * Otherwise the site would be displayed as empty
     */
    private function pagesPath(Config $config, App $app): string
    {
        $path = $config->getString('system.pages.path');
        $oldPath = $app->rootPath() . '/site/pages';

        if (!FileSystem::isDirectory($path, assertExists: false) && FileSystem::isDirectory($oldPath, assertExists: false)) {
            throw new RuntimeException(sprintf('The pages of the site must be moved from "%s" to "%s": the folder has changed in Formwork 3.0', $oldPath, $path));
        }

        return $path;
    }

    private function loadSchemes(Schemes $schemes, Config $config, Container $container): void
    {
        DynamicFieldValue::$varsLoader = static fn(): array => $container->get(DynamicFieldVars::class)->all();

        $schemes->loadFromPath($config->getString('system.schemes.paths.system'));
        $schemes->loadFromPath($config->getString('system.schemes.paths.site'));
    }

    private function languages(Config $config, Translations $translations, LanguagesFactory $languagesFactory): Languages
    {
        $languages = $languagesFactory->make($config->get('site.languages'));

        if (($currentTranslation = $languages->current() ?? $languages->default()) !== null) {
            $translations->setCurrent($currentTranslation->code());
        }

        return $languages;
    }

    private function templates(Config $config, TemplateFactory $templateFactory, Schemes $schemes): Templates
    {
        $templates = [];

        foreach (FileSystem::listFiles($config->getString('system.templates.path')) as $file) {
            if (FileSystem::extension($file) === 'php') {
                $name = FileSystem::name($file);

                // The templates of other contents cannot be used by the pages
                if (!$schemes->has("pages.{$name}") && $this->isItemTemplate($name, $schemes)) {
                    continue;
                }

                $templates[$name] = $templateFactory->make($name);
            }
        }

        return new Templates($templates);
    }

    /**
     * Return whether a template is used by the items of a content type
     */
    private function isItemTemplate(string $name, Schemes $schemes): bool
    {
        return array_any(
            $schemes->ids(),
            static fn(string $id): bool => str_starts_with($id, 'content.')
                && $schemes->get($id)->options()->get('template', Str::after($id, 'content.')) === $name,
        );
    }
}
