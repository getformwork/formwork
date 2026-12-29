<?php

namespace Formwork\Tests\Unit\Schemes;

use Formwork\Config\Config;
use Formwork\CoreServiceProvider;
use Formwork\Fields\FieldFactory;
use Formwork\Schemes\SchemeFactory;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Tests\BuildsTranslations;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CoreServiceProvider::class)]
#[UsesTempDirectory]
final class SchemesServiceTest extends TestCase
{
    use BuildsTranslations;

    protected function setUp(): void
    {
        parent::setUp();

        FileSystem::createDirectory(TESTS_TMP_PATH . '/schemes/system/pages', recursive: true);
        FileSystem::createDirectory(TESTS_TMP_PATH . '/schemes/site', recursive: true);
        FileSystem::write(TESTS_TMP_PATH . '/schemes/system/pages/page.yaml', "title: System page\n");
        FileSystem::write(TESTS_TMP_PATH . '/schemes/system/default.yaml', "title: Default\n");
    }

    public function testSystemSchemesAreLoaded(): void
    {
        $schemes = $this->resolve();

        $this->assertTrue($schemes->has('pages.page'));
        $this->assertTrue($schemes->has('default'));
        $this->assertSame('System page', $schemes->get('pages.page')->title());
    }

    public function testSiteSchemesOverrideSystemOnes(): void
    {
        FileSystem::createDirectory(TESTS_TMP_PATH . '/schemes/site/pages');
        FileSystem::write(TESTS_TMP_PATH . '/schemes/site/pages/page.yaml', "title: Site page\n");
        FileSystem::write(TESTS_TMP_PATH . '/schemes/site/pages/post.yaml', "title: Post\n");

        $schemes = $this->resolve();

        $this->assertSame('Site page', $schemes->get('pages.page')->title());
        $this->assertSame('Post', $schemes->get('pages.post')->title());
        $this->assertSame('Default', $schemes->get('default')->title());
    }

    private function resolve(): Schemes
    {
        $container = $this->container();

        $schemes = $container->get(Schemes::class);

        $this->assertTrue($container->has(SchemeFactory::class));
        $this->assertTrue($container->has(FieldFactory::class));

        return $schemes;
    }

    private function container(): Container
    {
        $config = new Config(['system' => [
            'schemes' => ['paths' => ['system' => TESTS_TMP_PATH . '/schemes/system', 'site' => TESTS_TMP_PATH . '/schemes/site']],
        ]], resolved: true);

        $container = new Container();
        new CoreServiceProvider()->register($container);
        $container->define(Container::class, $container);
        $container->define(Config::class, $config);
        $container->define(Translations::class, $this->translationsWith([]));

        return $container;
    }
}
