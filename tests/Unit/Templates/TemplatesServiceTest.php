<?php

namespace Formwork\Tests\Unit\Templates;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\CoreServiceProvider;
use Formwork\Schemes\SchemeFactory;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Site;
use Formwork\Templates\Template;
use Formwork\Templates\Templates;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use Formwork\View\ViewFactory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CoreServiceProvider::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class TemplatesServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FileSystem::createDirectory(TESTS_TMP_PATH . '/templates/assets', recursive: true);
        FileSystem::createDirectory(TESTS_TMP_PATH . '/templates/partials', recursive: true);
        FileSystem::write(TESTS_TMP_PATH . '/templates/page.php', 'page');
        FileSystem::write(TESTS_TMP_PATH . '/templates/post.php', 'post');
        FileSystem::write(TESTS_TMP_PATH . '/templates/readme.txt', 'not a template');
        FileSystem::write(TESTS_TMP_PATH . '/templates/partials/header.php', 'partial');
    }

    public function testEveryPhpFileOfTheTemplatesDirectoryIsATemplate(): void
    {
        $templates = $this->load();

        $this->assertInstanceOf(Templates::class, $templates);
        $this->assertEqualsCanonicalizing(['page', 'post'], $templates->keys());
        $this->assertContainsOnlyInstancesOf(Template::class, $templates);
    }

    public function testTemplatesKnowTheirNameAndScheme(): void
    {
        $templates = $this->load();

        $this->assertSame('post', $templates->get('post')?->name());
        $this->assertSame('pages.post', $templates->get('post')->scheme()->id());
    }

    public function testTemplatesWithoutASchemeAreAvailable(): void
    {
        FileSystem::write(TESTS_TMP_PATH . '/templates/orphan.php', 'orphan');

        $this->assertSame('pages.orphan', $this->load()->get('orphan')?->scheme()->id());
    }

    public function testNestedTemplatesAreNotListed(): void
    {
        $this->assertNotContains('header', $this->load()->keys());
    }

    private function load(): Templates
    {
        $config = new Config(['system' => ['templates' => ['path' => TESTS_TMP_PATH . '/templates']]], resolved: true);

        $container = new Container();
        new CoreServiceProvider()->register($container);
        $container->define(Container::class, $container);
        $container->define(Site::class, App::instance()->site());
        $container->define(ViewFactory::class, App::instance()->getService(ViewFactory::class));

        $container->define(App::class, App::instance());
        $container->define(Config::class, $config);
        $container->define(Schemes::class, App::instance()->schemes());
        $container->define(SchemeFactory::class, App::instance()->getService(SchemeFactory::class));

        return $container->get(Templates::class);
    }
}
