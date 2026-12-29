<?php

namespace Formwork\Tests\Unit\Files;

use Closure;
use Formwork\App;
use Formwork\Config\Config;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Files\FileFactory;
use Formwork\Log\Logger;
use Formwork\Parsers\Exceptions\ParseException;
use Formwork\Parsers\Yaml;
use Formwork\Services\Container;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Files\Fixtures\AssociatedFileFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

#[CoversClass(File::class)]
#[CoversClass(FileFactory::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class FileFactoryTest extends TestCase
{
    public function testMakeBuildsAFileAndLoadsItsMetadata(): void
    {
        $path = TESTS_TMP_PATH . '/sample.txt';
        FileSystem::write($path, 'hello');
        FileSystem::write($path . '.meta.yaml', "caption: Example\n");

        $file = new FileFactory(App::instance()->getService(Container::class), $this->config())->make($path);

        $this->assertSame(File::class, $file::class);
        $this->assertSame('Example', $file->get('caption'));
    }

    public function testInvalidMetadataAreIgnoredWithoutLosingThem(): void
    {
        $path = TESTS_TMP_PATH . '/sample.txt';
        FileSystem::write($path, 'hello');
        FileSystem::write($path . '.meta.yaml', "caption: [Example\n");

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->willThrowException(new RuntimeException('Cannot write'));
        TestApplication::replaceService(Logger::class, $logger);

        $file = App::instance()->getService(FileFactory::class)->make($path);

        $this->assertNull($file->get('caption'));

        $file->set('caption', 'New');

        try {
            $file->save();
            $this->fail('Expected a parse exception');
        } catch (ParseException) {
            $this->assertSame("caption: [Example\n", FileSystem::read($path . '.meta.yaml'));
        }
    }

    public function testMetadataDoNotReplaceThePropertiesOfTheFile(): void
    {
        $path = TESTS_TMP_PATH . '/sample.txt';
        FileSystem::write($path, 'hello');
        FileSystem::write($path . '.meta.yaml', "name: Other\nscheme: other\nsize: big\ncaption: Example\n");

        $file = App::instance()->getService(FileFactory::class)->make($path);

        $this->assertSame('sample.txt', $file->get('name'));
        $this->assertSame('5 B', $file->get('size'));
        $this->assertSame('files.file', $file->scheme()->id());
        $this->assertSame('Example', $file->get('caption'));

        $file->set('caption', 'New');
        $file->save();

        $this->assertSame(['name' => 'Other', 'scheme' => 'other', 'size' => 'big', 'caption' => 'New'], Yaml::parseFile($path . '.meta.yaml'));
    }

    public function testFilesOfADirectoryAreCreatedIfTheirExtensionIsAllowed(): void
    {
        FileSystem::createDirectory(TESTS_TMP_PATH . '/files');

        foreach (['b.png', 'a.jpg', 'c.txt', 'page.md', 'a.jpg.meta.yaml', 'without-extension'] as $name) {
            FileSystem::write(TESTS_TMP_PATH . '/files/' . $name, '');
        }

        $config = new Config(['system' => ['files' => [
            'metadataExtension' => '.meta.yaml',
            'allowedExtensions' => ['.png', '.jpg', '.md', '.yaml'],
        ]]], resolved: true);

        $fileFactory = new FileFactory(App::instance()->getService(Container::class), $config);

        $names = static fn(FileCollection $files): array => array_values($files->map(static fn(File $file): string => $file->name())->toArray());

        $this->assertSame(['a.jpg', 'b.png', 'page.md'], $names($fileFactory->makeFromDirectory(TESTS_TMP_PATH . '/files')));
        $this->assertSame(['a.jpg', 'b.png'], $names($fileFactory->makeFromDirectory(TESTS_TMP_PATH . '/files', '.md')));
        $this->assertSame([], $names($fileFactory->makeFromDirectory(TESTS_TMP_PATH . '/missing')));
    }

    public function testMakeBuildsTheDefaultFileClassWhenTheMimeTypeHasNoAssociation(): void
    {
        $path = TESTS_TMP_PATH . '/sample.txt';
        FileSystem::write($path, 'hello');
        $file = new File($path);
        $container = $this->createMock(Container::class);
        $container->expects($this->once())->method('build')->with(File::class, ['path' => $path, 'data' => []])->willReturn($file);

        $fileFactory = new FileFactory($container, $this->config(), ['image/png' => AssociatedFileFixture::class]);

        $this->assertSame($file, $fileFactory->make($path));
    }

    public function testMakeBuildsTheClassAssociatedWithTheDetectedMimeType(): void
    {
        $path = TESTS_TMP_PATH . '/sample.txt';
        FileSystem::write($path, 'hello');
        $associatedFile = new AssociatedFileFixture($path);
        $container = $this->createMock(Container::class);
        $container->expects($this->once())->method('build')->with(AssociatedFileFixture::class, ['path' => $path, 'data' => []])->willReturn($associatedFile);

        $fileFactory = new FileFactory($container, $this->config(), ['text/plain' => AssociatedFileFixture::class]);

        $this->assertSame($associatedFile, $fileFactory->make($path));
    }

    public function testMetadataAreGivenAlsoToTheAssociatedClassAndFactoryMethod(): void
    {
        $path = TESTS_TMP_PATH . '/sample.txt';
        FileSystem::write($path, 'hello');
        FileSystem::write($path . '.meta.yaml', "caption: Example\n");
        $container = App::instance()->getService(Container::class);

        foreach ([AssociatedFileFixture::class, [AssociatedFileFixture::class, 'fromPath']] as $association) {
            $file = new FileFactory($container, $this->config(), ['text/plain' => $association])->make($path);

            $this->assertInstanceOf(AssociatedFileFixture::class, $file);
            $this->assertSame('Example', $file->get('caption'));
        }
    }

    public function testMakeRejectsAContainerResultThatIsNotAFile(): void
    {
        $path = TESTS_TMP_PATH . '/sample.txt';
        FileSystem::write($path, 'hello');
        $container = $this->createStub(Container::class);
        $container->method('build')->willReturn(new stdClass());
        $config = new Config(['system' => ['files' => ['metadataExtension' => '.meta.yaml']]], resolved: true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains(sprintf('only instances of %s are allowed', File::class));
        new FileFactory($container, $config)->make($path);
    }

    public function testMakeCallsTheAssociatedFactoryMethodOnTheBuiltObject(): void
    {
        $path = TESTS_TMP_PATH . '/sample.txt';
        FileSystem::write($path, 'hello');
        $associatedFile = new AssociatedFileFixture($path);
        $container = $this->createMock(Container::class);
        $container->expects($this->once())->method('build')->with(AssociatedFileFixture::class, ['path' => $path, 'data' => []])->willReturn($associatedFile);
        $container->expects($this->once())->method('call')
            ->willReturnCallback(static fn(Closure $factory, array $parameters): mixed => $factory(...$parameters));

        $fileFactory = new FileFactory($container, $this->config(), ['text/plain' => [AssociatedFileFixture::class, 'fromPath']]);
        $file = $fileFactory->make($path);

        $this->assertNotSame($associatedFile, $file);
        $this->assertInstanceOf(AssociatedFileFixture::class, $file);
        $this->assertSame($path, $file->path());
        $this->assertSame('created', $file->origin);
    }

    private function config(): Config
    {
        return new Config(['system' => ['files' => ['metadataExtension' => '.meta.yaml']]], resolved: true);
    }
}
