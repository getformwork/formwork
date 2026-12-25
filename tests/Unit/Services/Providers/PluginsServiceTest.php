<?php

namespace Formwork\Tests\Unit\Services\Providers;

use Formwork\Cms\App;
use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Log\Handler\FileHandler;
use Formwork\Log\Handler\HandlerInterface;
use Formwork\Log\Logger;
use Formwork\Plugins\Plugins;
use Formwork\Services\Container;
use Formwork\Services\Providers\CoreServiceProvider;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Log\Fixtures\RecordingHandlerFixture;
use Formwork\Tests\Unit\Plugins\BuildsPlugins;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CoreServiceProvider::class)]
#[UsesTempDirectory]
final class PluginsServiceTest extends TestCase
{
    use BuildsPlugins;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlugins();
    }

    public function testPluginsOfThePluginsDirectoryAreLoadedByCamelCasedName(): void
    {
        $this->makePluginDirectory('loader-alpha');
        $this->makePluginDirectory('loader-beta');

        $plugins = $this->resolve();

        $this->assertEqualsCanonicalizing(['loaderAlpha', 'loaderBeta'], $plugins->keys());
    }

    public function testNothingIsLoadedWhenPluginsAreDisabled(): void
    {
        $this->makePluginDirectory('loader-disabled');

        $this->assertCount(0, $this->resolve(enabled: false));
    }

    public function testMissingPluginsDirectoryIsTolerated(): void
    {
        $this->assertCount(0, $this->resolve(path: TESTS_TMP_PATH . '/does-not-exist'));
    }

    public function testDirectoriesWithoutAPluginClassAreIgnored(): void
    {
        FileSystem::createDirectory($this->pluginsPath . '/loader-empty');
        FileSystem::write($this->pluginsPath . '/loader-empty/readme.md', 'not a plugin');
        $this->makePluginDirectory('loader-valid');

        $this->assertSame(['loaderValid'], $this->resolve()->keys());
    }

    public function testPluginsWithAMismatchingClassAreIgnored(): void
    {
        FileSystem::createDirectory($this->pluginsPath . '/loader-wrong');
        FileSystem::write($this->pluginsPath . '/loader-wrong/loader-wrong.php', "<?php\nnamespace Formwork\\Plugins;\nclass LoaderOtherPlugin extends Plugin {}\n");

        $this->assertCount(0, $this->resolve());
    }

    public function testPluginsWithInvalidIdsDoNotBringTheSiteDown(): void
    {
        FileSystem::createDirectory($this->pluginsPath . '/Loader_Invalid');
        FileSystem::write($this->pluginsPath . '/Loader_Invalid/Loader_Invalid.php', "<?php\nnamespace Formwork\\Plugins;\nclass LoaderInvalidPlugin extends Plugin {}\n");
        $this->makePluginDirectory('loader-fine');

        $plugins = $this->resolve();

        $this->assertSame(['loaderFine'], $plugins->keys());
    }

    public function testReasonsOfSkippedPluginsAreLogged(): void
    {
        FileSystem::createDirectory($this->pluginsPath . '/loader-missing');
        FileSystem::createDirectory($this->pluginsPath . '/loader-syntax');
        FileSystem::write($this->pluginsPath . '/loader-syntax/loader-syntax.php', "<?php\nclass {\n");
        $this->makePluginDirectory('loader-logged');

        $handler = new RecordingHandlerFixture();
        $this->assertSame(['loaderLogged'], $this->resolve(handler: $handler)->keys());

        $records = array_column($handler->records, 3);
        $reasons = array_column($records, 'reason', 'plugin');
        ksort($reasons);

        $this->assertSame(['loader-missing', 'loader-syntax'], array_keys($reasons));
        $this->assertStringContainsString('loader-missing.php" not found', (string) $reasons['loader-missing']);
        $this->assertStringContainsString('syntax error', (string) $reasons['loader-syntax']);
        $this->assertSame(['warning', 'warning'], array_column($handler->records, 1));
    }

    public function testErrorsWritingTheLogDoNotBringTheSiteDown(): void
    {
        FileSystem::createDirectory($this->pluginsPath . '/loader-unlogged');
        FileSystem::write(TESTS_TMP_PATH . '/not-a-directory', '');

        // The log cannot be written in a file
        $this->assertCount(0, $this->resolve(handler: new FileHandler(TESTS_TMP_PATH . '/not-a-directory/formwork.log')));
    }

    public function testFilesInThePluginsDirectoryAreIgnored(): void
    {
        FileSystem::write($this->pluginsPath . '/README.md', '# Plugins');
        $this->makePluginDirectory('loader-readme');

        $this->assertSame(['loaderReadme'], $this->resolve()->keys());
    }

    public function testLoadedPluginsAreNotInitialized(): void
    {
        $this->makePluginDirectory('loader-lazy');

        $this->assertFalse($this->resolve()->get('loaderLazy')?->isInitialized());
    }

    private function resolve(bool $enabled = true, ?string $path = null, HandlerInterface $handler = new RecordingHandlerFixture()): Plugins
    {
        $config = new Config(['system' => ['plugins' => ['enabled' => $enabled, 'path' => $path ?? $this->pluginsPath]]], resolved: true);

        $logger = new Logger(Logger::DEFAULT_CHANNEL);
        $logger->addHandler($handler);

        $container = new Container();
        new CoreServiceProvider()->register($container);
        $container->define(Container::class, $container);
        $container->define(App::class, App::instance());
        $container->define(Config::class, $config);
        $container->define(EventDispatcher::class, new EventDispatcher());
        $container->define(Logger::class, $logger);

        return $container->get(Plugins::class);
    }
}
