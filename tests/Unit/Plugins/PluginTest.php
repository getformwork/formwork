<?php

namespace Formwork\Tests\Unit\Plugins;

use Formwork\App;
use Formwork\Plugins\Plugin;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(Plugin::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class PluginTest extends TestCase
{
    use BuildsPlugins;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlugins();
    }

    // Identity

    public function testIdentityIsDerivedFromTheDirectoryName(): void
    {
        $plugin = $this->makePlugin('identity-demo');

        $this->assertSame('identity-demo', $plugin->id());
        $this->assertSame('identityDemo', $plugin->name());
        $this->assertSame('plugin:identity-demo', $plugin->namespace());
        $this->assertSame($this->pluginsPath . '/identity-demo', $plugin->path());
    }

    public function testTrailingSlashesInThePathDoNotChangeTheId(): void
    {
        $plugin = new class ($this->pluginsPath . '/slash-demo/', App::instance()) extends Plugin {};

        $this->assertSame('slash-demo', $plugin->id());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIdsProvider(): iterable
    {
        yield 'reserved id' => ['plugin'];
        yield 'uppercase' => ['Demo'];
        yield 'underscore' => ['my_plugin'];
        yield 'dot' => ['my.plugin'];
        yield 'space' => ['my plugin'];
        yield 'parent directory' => ['..'];
        yield 'current directory' => ['.'];
        yield 'unicode' => ['plügin'];
        yield 'trailing newline' => ["demo\n"];
    }

    #[DataProvider('invalidIdsProvider')]
    public function testInvalidIdsAreRejected(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid plugin id');

        new class ('/some/path/' . $id, App::instance()) extends Plugin {};
    }

    // Manifest

    public function testManifestIsReadFromPluginYaml(): void
    {
        $plugin = $this->makePlugin('manifest-demo', '', ['plugin.yaml' => "title: Demo\nversion: '2.0.0'\nconfig:\n  greeting: hi\n"]);

        $this->assertSame('Demo', $plugin->manifest()->title());
        $this->assertSame('2.0.0', $plugin->manifest()->version());
        $this->assertSame(['greeting' => 'hi'], $plugin->manifest()->config());
    }

    public function testInvalidManifestsAreReportedWithThePlugin(): void
    {
        $plugin = $this->makePlugin('manifest-invalid', '', ['plugin.yaml' => "requires: x\n"]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid manifest of plugin "manifest-invalid": Invalid property "requires"');

        $plugin->manifest();
    }

    public function testManifestIsLoadedOnce(): void
    {
        $plugin = $this->makePlugin('manifest-once', '', ['plugin.yaml' => "title: First\n"]);

        $this->assertSame($plugin->manifest(), $plugin->manifest());
    }

    public function testMissingManifestProducesAnEmptyOne(): void
    {
        $plugin = $this->makePlugin('manifest-missing');

        $this->assertNull($plugin->manifest()->title());
        $this->assertSame([], $plugin->manifest()->config());
    }

    public function testInvalidManifestPropertiesAreRejected(): void
    {
        $plugin = $this->makePlugin('manifest-invalid', '', ['plugin.yaml' => "unknown: yes\n"]);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid property "unknown"');

        $plugin->manifest();
    }

    // Event listeners

    public function testEventListenersAreDiscoveredFromPublicOnMethods(): void
    {
        $plugin = $this->makePlugin('listeners-demo', <<<'PHP'
                public function onPageLoaded(): void {}
                public function onResponseBeforeSend(): void {}
                protected function onProtected(): void {}
                private function onPrivate(): void {}
                public function notAListener(): void {}
            PHP);

        $this->assertSame([
            'pageLoaded'         => 'onPageLoaded',
            'responseBeforeSend' => 'onResponseBeforeSend',
        ], $plugin->getEventListeners());
    }

    public function testPluginsWithoutListenersRegisterNone(): void
    {
        $this->assertSame([], $this->makePlugin('listeners-none')->getEventListeners());
    }

    public function testRegularMethodsStartingWithOnAreNotTreatedAsListeners(): void
    {
        $plugin = $this->makePlugin('listeners-prefix', <<<'PHP'
                public function onlineUsers(): array { return []; }
                public function onion(): void {}
            PHP);

        $this->assertSame([], $plugin->getEventListeners(), 'Only "on" followed by an uppercase letter should register listeners.');
    }

    // Serialization and state

    public function testToArrayDescribesThePlugin(): void
    {
        $plugin = $this->makePlugin('array-demo', '', ['plugin.yaml' => "title: Demo\n"]);

        $array = $plugin->toArray();

        $this->assertSame('array-demo', $array['id']);
        $this->assertSame('arrayDemo', $array['name']);
        $this->assertSame($plugin->path(), $array['path']);
        $this->assertSame('Demo', $array['manifest']['title']);
        $this->assertFalse($array['enabled']);
        $this->assertFalse($array['initialized']);
    }

    public function testAutoloadIsOptional(): void
    {
        $this->assertNull($this->makePlugin('autoload-demo')->autoload());
    }

    public function testPluginsAreDisabledByDefault(): void
    {
        $this->assertFalse($this->makePlugin('disabled-demo')->isEnabled());
    }

    public function testEnabledStateIsReadFromTheConfigUnderTheCamelCaseName(): void
    {
        $plugin = $this->makePlugin('enabled-demo');
        App::instance()->config()->set('plugins.enabledDemo.enabled', true);

        $this->assertTrue($plugin->isEnabled());
    }

    public function testPluginsAreBootedOnce(): void
    {
        $plugin = new class ($this->pluginsPath . '/init-demo', App::instance()) extends Plugin {
            public int $boots = 0;

            public function boot(App $app): void
            {
                $this->boots++;
            }
        };

        $this->assertFalse($plugin->isInitialized());

        $plugin->initialize();
        $plugin->initialize();

        $this->assertSame(1, $plugin->boots);
        $this->assertTrue($plugin->isInitialized());
        $this->assertTrue($plugin->toArray()['initialized']);
    }

    // Scheme

    public function testSchemeFallsBackToTheBasePluginScheme(): void
    {
        $plugin = $this->makePlugin('scheme-default');

        $this->assertSame('plugins.plugin', $plugin->scheme()->id());
        $this->assertSame($plugin->scheme(), $plugin->scheme());
    }

    public function testLabelsOfTheSchemeAreTranslatedAlsoWhenThePluginIsDisabled(): void
    {
        $plugin = $this->makePlugin('scheme-labels', '', [
            'schemes/plugins/scheme-labels.yaml' => "title: '{{schemeLabels.title}}'\nfields: []\n",
            'translations/en.yaml'               => "schemeLabels.title: Labels\n",
        ]);

        $this->assertFalse($plugin->isEnabled());
        $this->assertSame('Labels', $plugin->scheme()->title());
    }

    public function testSchemeIsLoadedFromThePluginAndAlwaysExtendsTheBaseScheme(): void
    {
        $plugin = $this->makePlugin('scheme-custom', '', ['schemes/plugins/scheme-custom.yaml' => "title: Custom\nfields:\n  greeting:\n    type: text\n"]);

        $scheme = $plugin->scheme();

        $this->assertSame('plugins.scheme-custom', $scheme->id());
        $this->assertContains('greeting', $scheme->fields()->keys());
        $this->assertContains('enabled', $scheme->fields()->keys(), 'The base plugin scheme provides the "enabled" field');

        // The scheme is loaded only once, even by another instance of the plugin
        $this->assertSame($scheme, $this->makePlugin('scheme-custom')->scheme());
    }
}
