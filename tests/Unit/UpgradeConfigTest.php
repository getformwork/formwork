<?php

namespace Formwork\Tests\Unit;

use Formwork\App;
use Formwork\Pages\Page;
use Formwork\Pages\Pages;
use Formwork\Rector\Rules\PageMethodCallRector;
use Formwork\Rector\Rules\SiteMethodCallRector;
use Formwork\Site;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\UserCollection;
use Formwork\Users\Users;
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

    public function testRenamedMethodsExistOnlyWithTheirNewName(): void
    {
        $config = FileSystem::read(dirname(__DIR__, 2) . '/rector/3.0.php');

        preg_match_all('/^use (Formwork\\\\\S+\\\(\w+));$/m', $config, $imports);
        $classes = array_combine($imports[2], $imports[1]);

        preg_match_all("/new MethodCallRename\\((\\w+)::class, '(\\w+)', '(\\w+)'\\)/", $config, $matches, PREG_SET_ORDER);

        $this->assertNotEmpty($matches);

        foreach ($matches as [, $class, $old, $new]) {
            $this->assertFalse(method_exists($classes[$class], $old), "{$class}::{$old}() should not exist anymore");
            $this->assertTrue(method_exists($classes[$class], $new), "{$class}::{$new}() should exist");
        }
    }

    public function testMethodsOfTheSiteAreReplacedByExistingOnes(): void
    {
        require_once dirname(__DIR__, 2) . '/rector/Rules/SiteMethodCallRector.php';

        foreach ([Pages::class => SiteMethodCallRector::PAGES_METHODS, App::class => SiteMethodCallRector::APP_METHODS] as $class => $methods) {
            foreach ($methods as $old => $new) {
                $this->assertFalse(method_exists(Site::class, $old), "Site::{$old}() should not exist anymore");
                $this->assertTrue(method_exists($class, $new), "{$class}::{$new}() should exist");
            }
        }

        foreach (SiteMethodCallRector::USERS_METHODS as $old => $new) {
            $this->assertFalse(method_exists(UserCollection::class, $old), "UserCollection::{$old}() should not exist anymore");
            $this->assertTrue(method_exists(Users::class, $new), "Users::{$new}() should exist");
        }
    }

    public function testMethodsOfThePagesAreReplacedByExistingOnes(): void
    {
        require_once dirname(__DIR__, 2) . '/rector/Rules/PageMethodCallRector.php';

        foreach (PageMethodCallRector::RENAMED_METHODS as $old => $new) {
            $this->assertFalse(method_exists(Page::class, $old), "Page::{$old}() should not exist anymore");
            $this->assertTrue(method_exists(Page::class, $new), "Page::{$new}() should exist");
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
            $isVisible = fn (\Formwork\Pages\Page $item) => $item->isPublished();
            $user = fn (\Formwork\Cms\App $app) => $app->site()->users()->loggedIn();
            $key = fn (\Formwork\Exceptions\TranslatedException $e) => $e->getLanguageString();
            $all = function () use ($site) {
                return $site->descendants();
            };
            $path = $page?->contentPath() . $page->contentRelativePath();
            PHP);

        $root = dirname(__DIR__, 2);

        $expected = <<<'PHP'
            <?php foreach ($site->pages()->published() as $item): ?>
            <a href="<?= $site->uri() ?>"><?= $page->site()->content('pages')->find('/blog/')->title() ?></a>
            <?php endforeach ?>
            <?php foreach ($site->pages() as $item): ?>
            <?= $site->pages()->listed()->first()->title() ?>
            <?= $site->users()->count() ?>
            <?php endforeach ?>
            <?php
            $app->site()->setCurrentPage($site->content('pages')->error());
            $isVisible = fn (\Formwork\Pages\Page $item) => $item->published();
            $user = fn (\Formwork\App $app) => $app->site()->content('users')->current();
            $key = fn (\Formwork\Translations\Exceptions\TranslatedException $e) => $e->getTranslationKey();
            $all = function () use ($site) {
                return $site->content('pages')->all();
            };
            $path = $page?->path() . $page->relativePath();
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
