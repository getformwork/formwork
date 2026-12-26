<?php

namespace Formwork\Tests\Unit;

use Formwork\App;
use Formwork\Pages\Pages;
use Formwork\Rector\Rules\SiteMethodCallRector;
use Formwork\Site;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\Process;

/**
 * The Rector config used to update templates and plugins must follow the actual names of classes and methods
 */
#[CoversNothing]
#[UsesTempDirectory]
final class UpgradeConfigTest extends TestCase
{
    /**
     * Namespaces of the plugins which were part of Formwork
     */
    private const array PLUGIN_NAMESPACES = ['Formwork\Backup', 'Formwork\Panel', 'Formwork\Statistics'];

    public function testRenamedClassesExistOnlyWithTheirNewName(): void
    {
        $config = FileSystem::read(dirname(__DIR__, 2) . '/rector/3.0.php');

        preg_match_all("/'(Formwork\\\\[^']+)' *=> '(Formwork\\\\[^']+)'/", $config, $matches, PREG_SET_ORDER);

        $this->assertNotEmpty($matches);

        foreach ($matches as [, $old, $new]) {
            $this->assertFalse($this->isDefined($old), "{$old} should not exist anymore");

            if (!array_any(self::PLUGIN_NAMESPACES, fn(string $namespace): bool => str_starts_with($new, $namespace . '\\'))) {
                $this->assertTrue($this->isDefined($new), "{$new} should exist");
            }
        }
    }

    public function testMethodsOfTheSiteAreReplacedByExistingOnes(): void
    {
        require_once dirname(__DIR__, 2) . '/rector/Rules/SiteMethodCallRector.php';

        foreach ([Pages::class => SiteMethodCallRector::PAGES_METHODS, App::class => SiteMethodCallRector::APP_METHODS] as $class => $methods) {
            foreach ($methods as $old => $new) {
                // The site still has a method to get the pages, but it does not return a collection anymore
                $this->assertSame($old === 'pages', method_exists(Site::class, $old), "Site::{$old}() should not exist anymore");
                $this->assertTrue(method_exists($class, $new), "{$class}::{$new}() should exist");
            }
        }
    }

    public function testTemplatesAndPluginsAreUpdated(): void
    {
        $file = TESTS_TMP_PATH . '/template.php';

        FileSystem::write($file, <<<'PHP'
            <?php foreach ($site->children()->published() as $item): ?>
            <a href="<?= $site->uri() ?>"><?= $page->site()->findPage('/blog/')->title() ?></a>
            <?php endforeach ?>
            <?php foreach ($site->pages() as $item): ?>
            <?= $site->pages()->listed()->first()->title() ?>
            <?= $site->users()->count() ?>
            <?php endforeach ?>
            <?php
            $app->site()->setCurrentPage($site->errorPage());
            $isVisible = fn (\Formwork\Pages\Page $item) => $item->published();
            $all = function () use ($site) {
                return $site->descendants();
            };
            PHP);

        $root = dirname(__DIR__, 2);

        $expected = <<<'PHP'
            <?php foreach ($site->pages()->children()->published() as $item): ?>
            <a href="<?= $site->uri() ?>"><?= $page->site()->pages()->find('/blog/')->title() ?></a>
            <?php endforeach ?>
            <?php foreach ($site->pages()->children() as $item): ?>
            <?= $site->pages()->children()->listed()->first()->title() ?>
            <?= $site->users()->count() ?>
            <?php endforeach ?>
            <?php
            $app->setCurrentPage($site->pages()->error());
            $isVisible = fn (\Formwork\Pages\Page $item) => $item->isPublished();
            $all = function () use ($site) {
                return $site->pages()->all();
            };
            PHP;

        // Files already updated must not change again
        $updatedFile = TESTS_TMP_PATH . '/updated.php';
        FileSystem::write($updatedFile, $expected);

        $process = new Process([PHP_BINARY, "{$root}/vendor/bin/rector", 'process', $file, $updatedFile, "--config={$root}/rector/3.0.php", '--no-diffs']);
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getOutput() . $process->getErrorOutput());
        $this->assertSame($expected, FileSystem::read($file));
        $this->assertSame($expected, FileSystem::read($updatedFile));
    }

    private function isDefined(string $name): bool
    {
        return class_exists($name) || interface_exists($name) || trait_exists($name);
    }
}
