<?php

namespace Formwork\Tests\Unit\Panel\Modals;

use Formwork\Cms\App;
use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\FieldFactory;
use Formwork\Panel\Modals\Modal;
use Formwork\Panel\Modals\ModalButton;
use Formwork\Panel\Modals\ModalCollection;
use Formwork\Panel\Modals\ModalFactory;
use Formwork\Panel\Modals\Modals;
use Formwork\Plugins\PluginFactory;
use Formwork\Plugins\Plugins;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Plugins\BuildsPlugins;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translations;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use UnexpectedValueException;

#[CoversClass(ModalFactory::class)]
#[CoversClass(Modals::class)]
#[CoversClass(ModalCollection::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class ModalFactoryTest extends TestCase
{
    use BuildsPlugins;

    private string $modalsPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->modalsPath = TESTS_TMP_PATH . '/modals';
        FileSystem::createDirectory($this->modalsPath);
        FileSystem::write($this->modalsPath . '/confirm.yaml', "title: 'Sure?'\nmessage: 'Really?'\nsize: large\nbuttons:\n    ok:\n        label: Ok\n");
    }

    public function testModalIsCreatedFromItsDefinition(): void
    {
        $modal = $this->factory()->make('confirm');

        $this->assertInstanceOf(Modal::class, $modal);
        $this->assertSame('confirmModal', $modal->id());
        $this->assertSame('Sure?', $modal->title());
        $this->assertSame('Really?', $modal->message());
        $this->assertSame('large', $modal->size());
        $this->assertInstanceOf(ModalButton::class, $button = $modal->buttons()->get('ok'));
        $this->assertSame('Ok', $button->label());
    }

    public function testModalWithoutADefinitionIsRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Unexpected missing title');

        $this->factory()->make('missing');
    }

    public function testModalsAreAddedByName(): void
    {
        $modals = new Modals($this->factory());

        $modals->add('confirm');

        $this->assertTrue($modals->has('confirm'));
        $this->assertCount(1, $modals);
        $this->assertInstanceOf(Modal::class, $added = $modals->get('confirm'));
        $this->assertSame('confirmModal', $added->id());
    }

    public function testModalsAreAddedOnlyOnce(): void
    {
        $modals = new Modals($this->factory());

        $modals->add('confirm');
        $first = $modals->get('confirm');
        $modals->add('confirm');

        $this->assertCount(1, $modals);
        $this->assertSame($first, $modals->get('confirm'));
    }

    public function testNamespacedModalsAreDefinedByTheirPlugin(): void
    {
        $factory = $this->factory($this->plugins());

        $this->assertSame('Sure?', $factory->make('confirm')->title());
        $this->assertSame('Foo', $factory->make('@plugin:modals-demo.foo')->title());
        $this->assertSame('Bar', $factory->make('@plugin:modals-demo.nested.bar')->title());
        $this->assertSame('@plugin:modals-demo.fooModal', $factory->make('@plugin:modals-demo.foo')->id());
    }

    public function testPluginModalsAreNotLookedForWithoutTheNamespace(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Unexpected missing title');

        $this->factory($this->plugins())->make('foo');
    }

    public function testModalsOfPluginsNotInitializedAreRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Unknown namespace "plugin:modals-idle" of the modal "@plugin:modals-idle.foo"');

        $this->factory($this->plugins())->make('@plugin:modals-idle.foo');
    }

    /**
     * Create the plugins with modals, initializing only the first one
     */
    private function plugins(): Plugins
    {
        $this->setUpPlugins();

        $this->makePluginDirectory('modals-demo', files: [
            'modals/foo.yaml'        => "title: 'Foo'\n",
            'modals/nested/bar.yaml' => "title: 'Bar'\n",
        ]);
        $this->makePluginDirectory('modals-idle', files: ['modals/foo.yaml' => "title: 'Idle'\n"]);

        $container = new Container();
        $container->define(Container::class, $container);
        $container->define(App::class, App::instance());

        $plugins = new Plugins(App::instance()->config(), new PluginFactory($container), new EventDispatcher(), $container);
        $plugins->load('modalsDemo', $this->pluginsPath . '/modals-demo');
        $plugins->load('modalsIdle', $this->pluginsPath . '/modals-idle');
        $plugins->initialize('modalsDemo');

        return $plugins;
    }

    private function factory(?Plugins $plugins = null): ModalFactory
    {
        $app = App::instance();

        $config = new Config(['system' => array_replace_recursive($app->config()->get('system'), ['panel' => ['paths' => ['modals' => $this->modalsPath]]])], resolved: true);
        $translations = new Translations($config);
        $translations->loadFromPath(dirname(__DIR__, 4) . '/formwork/translations');
        $translations->setCurrent('en');

        $app->getService(Schemes::class);

        return new ModalFactory($config, $translations, $app->getService(FieldFactory::class), $plugins);
    }
}
