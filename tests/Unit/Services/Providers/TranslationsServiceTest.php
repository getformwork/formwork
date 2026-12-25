<?php

namespace Formwork\Tests\Unit\Services\Providers;

use Formwork\Config\Config;
use Formwork\Services\Container;
use Formwork\Services\Providers\CoreServiceProvider;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CoreServiceProvider::class)]
#[UsesTempDirectory]
final class TranslationsServiceTest extends TestCase
{
    private string $systemPath;

    private string $sitePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->systemPath = TESTS_TMP_PATH . '/translations/system';
        $this->sitePath = TESTS_TMP_PATH . '/translations/site';
        FileSystem::createDirectory($this->systemPath, recursive: true);
        FileSystem::write($this->systemPath . '/en.yaml', "greeting: Hello\nsystem.only: System\n");
        FileSystem::write($this->systemPath . '/it.yaml', "greeting: Ciao\n");
    }

    public function testSystemTranslationsAreLoaded(): void
    {
        $translations = $this->resolve();

        $this->assertTrue($translations->has('en'));
        $this->assertTrue($translations->has('it'));
        $this->assertSame('Ciao', $translations->get('it')->translate('greeting'));
    }

    public function testSiteTranslationsAreOptional(): void
    {
        $this->assertFalse(FileSystem::isDirectory($this->sitePath, assertExists: false));

        $this->assertCount(2, $this->resolve()->getAll());
    }

    public function testSiteTranslationsExtendAndOverrideTheSystemOnes(): void
    {
        FileSystem::createDirectory($this->sitePath, recursive: true);
        FileSystem::write($this->sitePath . '/en.yaml', "greeting: Welcome\nsite.only: Site\n");
        FileSystem::write($this->sitePath . '/fr.yaml', "greeting: Bonjour\n");

        $translations = $this->resolve();

        $translation = $translations->get('en');
        $this->assertSame('Welcome', $translation->translate('greeting'));
        $this->assertSame('System', $translation->translate('system.only'));
        $this->assertSame('Site', $translation->translate('site.only'));
        $this->assertTrue($translations->has('fr'));
    }

    public function testTranslationsAreResolvedOnlyOnce(): void
    {
        $container = $this->container();

        $this->assertSame($container->get(Translations::class), $container->get(Translations::class));
    }

    private function resolve(): Translations
    {
        return $this->container()->get(Translations::class);
    }

    private function container(): Container
    {
        $config = new Config(['system' => ['translations' => [
            'fallback' => 'en',
            'paths'    => ['system' => $this->systemPath, 'site' => $this->sitePath],
        ]]], resolved: true);

        $container = new Container();
        new CoreServiceProvider()->register($container);
        $container->define(Container::class, $container);
        $container->define(Config::class, $config);

        return $container;
    }
}
