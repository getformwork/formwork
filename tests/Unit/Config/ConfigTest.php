<?php

namespace Formwork\Tests\Unit\Config;

use Formwork\Config\Config;
use Formwork\Config\Exceptions\ConfigLoadingException;
use Formwork\Config\Exceptions\ConfigResolutionException;
use Formwork\Config\Exceptions\UnresolvedConfigException;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(Config::class)]
#[UsesTempDirectory]
final class ConfigTest extends TestCase
{
    public function testHasAndHasMultipleDistinguishPresentNullFromMissingKeys(): void
    {
        $config = new Config(['present' => null, 'nested' => ['value' => false]], resolved: true);

        $this->assertTrue($config->has('present'));
        $this->assertTrue($config->has('nested.value'));
        $this->assertFalse($config->has('nested.missing'));
        $this->assertTrue($config->hasMultiple(['present', 'nested.value']));
        $this->assertFalse($config->hasMultiple(['present', 'nested.missing']));
    }

    public function testGetSupportsNestedPathsDefaultsAndExplicitNullValues(): void
    {
        $config = new Config([
            'site' => [
                'name'     => 'Formwork',
                'nullable' => null,
            ],
        ], resolved: true);

        $this->assertSame('Formwork', $config->get('site.name'));
        $this->assertNull($config->get('site.nullable', 'fallback'));
        $this->assertSame('fallback', $config->get('site.missing', 'fallback'));
        $this->assertSame('fallback', $config->get('missing', 'fallback'));
    }

    public function testGetMultipleReturnsRequestedKeysWithTheSharedDefault(): void
    {
        $config = new Config(['site' => ['name' => 'Formwork']], resolved: true);

        $this->assertSame([
            'site.name'    => 'Formwork',
            'site.missing' => null,
        ], $config->getMultiple(['site.name', 'site.missing']));
        $this->assertSame([
            'site.name'    => 'Formwork',
            'site.missing' => 'fallback',
        ], $config->getMultiple(['site.name', 'site.missing'], 'fallback'));
    }

    #[DataProvider('typedGetterProvider')]
    public function testTypedGettersReturnTheirDeclaredTypes(string $getter, string $key, mixed $value): void
    {
        $config = new Config([$key => $value], resolved: true);

        $this->assertSame($value, $config->{$getter}($key));
    }

    /**
     * @return iterable<string, array{string, string, mixed}>
     */
    public static function typedGetterProvider(): iterable
    {
        yield 'string' => ['getString', 'name', 'Formwork'];
        yield 'boolean' => ['getBool', 'enabled', true];
        yield 'integer' => ['getInt', 'attempts', 3];
        yield 'float' => ['getFloat', 'ratio', 0.5];
        yield 'array' => ['getArray', 'paths', ['site' => '/site']];
    }

    #[DataProvider('invalidTypedGetterProvider')]
    public function testTypedGettersRejectValuesOfTheWrongType(string $getter, string $key, mixed $value, string $type): void
    {
        $config = new Config([$key => $value], resolved: true);

        $this->expectException(UnexpectedValueException::class);
        $article = in_array($type, ['integer', 'array'], true) ? 'an' : 'a';
        $this->expectExceptionMessageIsOrContains(sprintf('Config value for key "%s" is not %s %s', $key, $article, $type));
        $config->{$getter}($key);
    }

    /**
     * @return iterable<string, array{string, string, mixed, string}>
     */
    public static function invalidTypedGetterProvider(): iterable
    {
        yield 'string rejects null' => ['getString', 'name', null, 'string'];
        yield 'boolean rejects integer' => ['getBool', 'enabled', 1, 'boolean'];
        yield 'integer rejects numeric string' => ['getInt', 'attempts', '3', 'integer'];
        yield 'float rejects integer' => ['getFloat', 'ratio', 1, 'float'];
        yield 'array rejects string' => ['getArray', 'paths', '/site', 'array'];
    }

    public function testTypedGettersRejectMissingKeysWithoutADefault(): void
    {
        $config = new Config(resolved: true);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('Config value for key "missing" is not a string, got null');
        $config->getString('missing');
    }

    public function testTypedGettersAcceptTypedDefaultsForMissingValues(): void
    {
        $config = new Config(resolved: true);

        $this->assertSame('default', $config->getString('name', 'default'));
        $this->assertFalse($config->getBool('enabled', false));
        $this->assertSame(7, $config->getInt('attempts', 7));
        $this->assertEqualsWithDelta(0.25, $config->getFloat('ratio', 0.25), PHP_FLOAT_EPSILON);
        $this->assertSame(['site'], $config->getArray('paths', ['site']));
    }

    public function testSetAndSetMultipleCreateAndOverrideNestedValues(): void
    {
        $config = new Config(['system' => ['debug' => false]], resolved: true);

        $config->set('system.debug', true);
        $config->set('system.paths.cache', '/cache');
        $config->setMultiple(['system.name' => 'Formwork', 'nullable' => null]);

        $this->assertSame([
            'system' => [
                'debug' => true,
                'paths' => ['cache' => '/cache'],
                'name'  => 'Formwork',
            ],
            'nullable' => null,
        ], $config->toArray());
    }

    public function testToArrayReturnsTheResolvedNestedConfig(): void
    {
        $data = ['system' => ['paths' => ['site' => '/site']], 'enabled' => true];
        $config = new Config($data, resolved: true);

        $this->assertSame($data, $config->toArray());
    }

    public function testValuesCannotBeReadBeforeResolution(): void
    {
        $config = new Config(['name' => 'Formwork']);

        $this->expectException(UnresolvedConfigException::class);
        $config->get('name');
    }

    public function testResolveSubstitutesVariablesAndReferencesInNestedValues(): void
    {
        $config = new Config([
            'paths' => [
                'root'  => '${%ROOT_PATH%}',
                'site'  => '${paths.root}/site',
                'cache' => '${CACHE_PATH}/cache',
            ],
        ]);

        $config->resolve([
            '%ROOT_PATH%' => '/project',
            'CACHE_PATH'  => '/tmp',
        ]);

        $this->assertTrue($config->has('paths.site'));
        $this->assertSame('/project', $config->get('paths.root'));
        $this->assertSame('/project/site', $config->get('paths.site'));
        $this->assertSame('/tmp/cache', $config->get('paths.cache'));
        $this->assertSame('/project/site', $config->toArray()['paths']['site']);
    }

    public function testResolveRejectsAnUndefinedReference(): void
    {
        $config = new Config(['path' => '${missing.path}']);

        $this->expectException(ConfigResolutionException::class);
        $this->expectExceptionMessageIsOrContains('undefined key or variable "missing.path"');
        $config->resolve();
    }

    public function testResolveRejectsAReferenceToANonStringValue(): void
    {
        $config = new Config(['port' => 8080, 'url' => 'http://localhost:${port}']);

        $this->expectException(ConfigResolutionException::class);
        $this->expectExceptionMessageIsOrContains('non-string "port"');
        $config->resolve();
    }

    public function testResolveRejectsCircularReferences(): void
    {
        $config = new Config(['first' => '${second}', 'second' => '${first}']);

        $this->expectException(ConfigResolutionException::class);
        $this->expectExceptionMessageIsOrContains('Cannot resolve a config value with circular reference');
        $config->resolve();
    }

    public function testResolveInterpolatesEveryReferenceInAValueAndLeavesOtherValuesUntouched(): void
    {
        $config = new Config([
            'name'   => 'Formwork',
            'tag'    => 'cms',
            'title'  => '${name} (${tag})',
            'count'  => 5,
            'flag'   => true,
            'nested' => ['label' => '${name}/${nested.suffix}', 'suffix' => 'docs'],
            'list'   => ['${name}', 'plain'],
        ]);

        $config->resolve();

        $this->assertSame([
            'name'   => 'Formwork',
            'tag'    => 'cms',
            'title'  => 'Formwork (cms)',
            'count'  => 5,
            'flag'   => true,
            'nested' => ['label' => 'Formwork/docs', 'suffix' => 'docs'],
            'list'   => ['Formwork', 'plain'],
        ], $config->toArray());
    }

    public function testResolvePrefersConfigKeysOverVariablesWithTheSameName(): void
    {
        $config = new Config(['shared' => 'from config', 'value' => '${shared}']);

        $config->resolve(['shared' => 'from variables']);

        $this->assertSame('from config', $config->get('value'));
    }

    public function testResolveResolvesReferencesRegardlessOfTheirDefinitionOrder(): void
    {
        $config = new Config([
            'url'  => '${base}/index',
            'base' => '${%ROOT%}/site',
        ]);

        $config->resolve(['%ROOT%' => '/project']);

        $this->assertSame('/project/site', $config->get('base'));
        $this->assertSame('/project/site/index', $config->get('url'));
    }

    public function testResolveDoesNotInterpolateEscapedReferences(): void
    {
        $config = new Config(['name' => 'Formwork', 'literal' => '\${name}']);

        $config->resolve();

        $this->assertSame('${name}', $config->getString('literal'));
    }

    public function testEscapedValuesAreResolvedToTheOriginalOnes(): void
    {
        $values = ['name' => '${name}', 'nested' => ['a ${%PATH%} b ${c.d}', '\${name}', '$name', '${no spaces}', 1, null, true]];

        $escaped = Config::escapeValues($values);
        $this->assertSame('\${name}', $escaped['name']);

        $config = new Config($escaped);
        $config->resolve();
        $this->assertSame($values, $config->toArray());
    }

    public function testValuesOutsideTheConfigAreResolvedWithIt(): void
    {
        // What was escaped in the config is a literal value once it is resolved
        $config = new Config(['site' => ['path' => '/site', 'literal' => '\${unknown}']]);
        $config->resolve();

        $this->assertSame(
            ['a' => ['/site/files', 1], 'b' => '/root', 'c' => '${unknown}', 'd' => '${site.path}'],
            $config->resolveValues(['a' => ['${site.path}/files', 1], 'b' => '${%ROOT%}', 'c' => '${site.literal}', 'd' => '\${site.path}'], ['%ROOT%' => '/root']),
        );
        $this->assertSame(['path' => '/site', 'literal' => '${unknown}'], $config->get('site'));
    }

    public function testLoadFileLoadsYamlIntoACamelCaseKey(): void
    {
        $path = TESTS_TMP_PATH . '/site-name.yaml';
        FileSystem::write($path, "name: Formwork\noptions:\n  enabled: true\n");
        $config = new Config(resolved: true);

        $config->loadFile($path);

        $this->assertSame('Formwork', $config->getString('siteName.name'));
        $this->assertTrue($config->getBool('siteName.options.enabled'));
    }

    public function testLoadFileLoadsPhpAndMergesWithExistingConfig(): void
    {
        $path = TESTS_TMP_PATH . '/settings.php';
        FileSystem::write($path, "<?php return ['enabled' => true, 'nested' => ['loaded' => 'yes']];\n");
        $config = new Config([
            'settings' => [
                'existing' => 'kept',
                'nested'   => ['original' => 'kept'],
            ],
        ], resolved: true);

        $config->loadFile($path);

        $this->assertTrue($config->getBool('settings.enabled'));
        $this->assertSame('kept', $config->getString('settings.existing'));
        $this->assertSame('kept', $config->getString('settings.nested.original'));
        $this->assertSame('yes', $config->getString('settings.nested.loaded'));
    }

    public function testLoadFileSupportsAPrefixForPluginConfig(): void
    {
        $path = TESTS_TMP_PATH . '/example.yaml';
        FileSystem::write($path, "enabled: true\n");
        $config = new Config(resolved: true);

        $config->loadFile($path, 'plugins');

        $this->assertTrue($config->getBool('plugins.example.enabled'));
    }

    public function testLoadFromPathLoadsEachSupportedConfigFile(): void
    {
        FileSystem::write(TESTS_TMP_PATH . '/first.yaml', "name: First\n");
        FileSystem::write(TESTS_TMP_PATH . '/second.php', "<?php return ['enabled' => false];\n");
        $config = new Config(resolved: true);

        $config->loadFromPath(TESTS_TMP_PATH);

        $this->assertSame('First', $config->getString('first.name'));
        $this->assertFalse($config->getBool('second.enabled'));
    }

    public function testLoadFromPathRejectsUnsupportedFiles(): void
    {
        FileSystem::write(TESTS_TMP_PATH . '/first.yaml', "name: First\n");
        FileSystem::write(TESTS_TMP_PATH . '/notes.txt', 'not a config file');

        $this->expectException(ConfigLoadingException::class);
        $this->expectExceptionMessageIsOrContains('Unsupported config file type "txt"');
        new Config(resolved: true)->loadFromPath(TESTS_TMP_PATH);
    }

    public function testLoadFileRejectsMissingFiles(): void
    {
        $path = TESTS_TMP_PATH . '/missing.yaml';

        $this->expectException(ConfigLoadingException::class);
        $this->expectExceptionMessageIsOrContains(sprintf('Config file "%s" does not exist', $path));
        new Config()->loadFile($path);
    }

    public function testLoadFileRejectsUnsupportedExtensions(): void
    {
        $path = TESTS_TMP_PATH . '/settings.json';
        FileSystem::write($path, '{}');

        $this->expectException(ConfigLoadingException::class);
        $this->expectExceptionMessageIsOrContains('Unsupported config file type "json"');
        new Config()->loadFile($path);
    }

    public function testFromArrayReconstructsAResolvedConfig(): void
    {
        $config = Config::fromArray([
            'config' => ['system' => ['enabled' => true]],
        ]);

        $this->assertTrue($config->getBool('system.enabled'));
        $this->assertSame(['system' => ['enabled' => true]], $config->toArray());
    }

    public function testUnresolvedConfigCanBeModifiedButNotRead(): void
    {
        $config = new Config();

        $this->assertFalse($config->has('missing'));
        $this->assertTrue($config->hasMultiple([]));

        $config->set('name', 'Formwork');
        $this->assertTrue($config->has('name'));

        $this->expectException(UnresolvedConfigException::class);
        $config->toArray();
    }
}
