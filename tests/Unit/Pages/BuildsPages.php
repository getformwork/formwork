<?php

namespace Formwork\Tests\Unit\Pages;

use Formwork\App;
use Formwork\Pages\Page;
use Formwork\Pages\PageCollectionFactory;
use Formwork\Pages\Pages;
use Formwork\Pages\PaginationFactory;
use Formwork\Pages\Status\PageStatuses;
use Formwork\Tests\TestCase;
use Formwork\Utils\FileSystem;
use Psr\Log\LoggerInterface;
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
    protected function pagesFromFixture(string $fixturePath = __DIR__ . '/Fixtures/site'): Pages
    {
        $path = FileSystem::joinPaths(TESTS_TMP_PATH, 'pages-' . ++$this->directoryCounter);
        FileSystem::copyDirectory($fixturePath, $path);

        return $this->pagesFromPath($path);
    }

    /**
     * Get the pages of an existing content directory
     */
    protected function pagesFromPath(string $path, ?LoggerInterface $logger = null): Pages
    {
        $app = App::instance();

        return new Pages(
            'pages',
            $path,
            $app->config(),
            $app->languages(),
            $app->templates(),
            $app->schemes(),
            $app->getService(PageCollectionFactory::class),
            $app->getService(PaginationFactory::class),
            $app->getService(PageStatuses::class),
            $app->events(),
            logger: $logger,
        );
    }

    /**
     * Get the pages written from a map of relative paths to file contents
     *
     * @param array<string, string> $files
     */
    protected function pagesFromFiles(array $files, ?LoggerInterface $logger = null): Pages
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

        return $this->pagesFromPath($path, $logger);
    }

    /**
     * Get a page read again from its files
     */
    protected function readAgain(Page $page): Page
    {
        return $this->pageAt($this->pagesFromPath($this->pagesOf($page)->path()), (string) $page->route());
    }

    protected function pageAt(Pages $pages, string $route, ?string $language = null): Page
    {
        return $pages->find($route, $language) ?? $this->fail(sprintf('Page %s was not found', $route));
    }

    /**
     * Get the pages which a page belongs to, which are the ones of the application if they have not been given
     */
    protected function pagesOf(Page $page): Pages
    {
        return new ReflectionProperty(Page::class, 'pages')->getValue($page) ?? App::instance()->site()->content('pages');
    }
}
