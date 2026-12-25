<?php

namespace Formwork\Tests\Unit\Pages;

use Formwork\App;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\PageContentType;
use Formwork\Pages\PageFactory;
use Formwork\Tests\TestCase;
use Formwork\Utils\FileSystem;
use ReflectionProperty;

/**
 * Builds pages over copies of directory trees in the temporary path
 *
 * @mixin TestCase
 */
trait BuildsPages
{
    private int $directoryCounter = 0;

    /**
     * Get the pages of a copy of the given fixture directory
     */
    protected function pagesFromFixture(string $fixturePath = __DIR__ . '/Fixtures/site'): PageContentType
    {
        $path = FileSystem::joinPaths(TESTS_TMP_PATH, 'pages-' . ++$this->directoryCounter);
        FileSystem::copyDirectory($fixturePath, $path);

        return $this->pagesFromPath($path);
    }

    /**
     * Get the pages of an existing content directory
     */
    protected function pagesFromPath(string $path): PageContentType
    {
        $app = App::instance();

        return new PageContentType(
            'pages',
            $path,
            $app->config(),
            $app->languages(),
            $app->templates(),
            $app->schemes(),
            $app->getService(PageFactory::class),
            $app->getService(PageCollectionFactory::class),
            $app->events(),
        );
    }

    /**
     * Get the pages written from a map of relative paths to file contents
     *
     * @param array<string, string> $files
     */
    protected function pagesFromFiles(array $files): PageContentType
    {
        $path = FileSystem::joinPaths(TESTS_TMP_PATH, 'pages-' . ++$this->directoryCounter);
        FileSystem::createDirectory($path, recursive: true);

        foreach ($files as $relativePath => $content) {
            $file = $path . '/' . $relativePath;
            if (!FileSystem::isDirectory(dirname($file), assertExists: false)) {
                FileSystem::createDirectory(dirname($file), recursive: true);
            }
            FileSystem::write($file, $content);
        }

        return $this->pagesFromPath($path);
    }

    protected function pageAt(PageContentType $pages, string $route): Page
    {
        return $pages->find($route) ?? $this->fail(sprintf('Page %s was not found', $route));
    }

    /**
     * Get the content type a page belongs to, which is the one of the application if it has not been given
     */
    protected function contentTypeOf(Page $page): PageContentType
    {
        return new ReflectionProperty(Page::class, 'contentType')->getValue($page) ?? App::instance()->content('pages');
    }
}
