<?php

namespace Formwork\Tests\Unit\Files;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Files\Events\FileAfterReplaceEvent;
use Formwork\Files\Events\FileAfterUploadEvent;
use Formwork\Files\Exceptions\InvalidFileNameException;
use Formwork\Files\Exceptions\InvalidSvgException;
use Formwork\Files\Exceptions\MimeTypeNotAllowedException;
use Formwork\Files\File;
use Formwork\Files\FileFactory;
use Formwork\Files\FileUploader;
use Formwork\Http\Exceptions\UploadedFileMoveException;
use Formwork\Http\Exceptions\UploadFailedException;
use Formwork\Http\Files\UploadedFile;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(FileUploader::class)]
#[CoversClass(UploadedFileMoveException::class)]
#[CoversClass(InvalidFileNameException::class)]
#[CoversClass(InvalidSvgException::class)]
#[CoversClass(MimeTypeNotAllowedException::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class FileUploaderTest extends TestCase
{
    public function testAllowedMimeTypesAreDerivedFromConfiguredExtensions(): void
    {
        $fileUploader = new FileUploader($this->config(['txt', 'jpg']), new FileFactory(new Container(), $this->config(['txt', 'jpg'])));

        $this->assertSame(['text/plain', 'image/jpeg'], $fileUploader->allowedMimeTypes());
    }

    #[DataProvider('uploadErrorProvider')]
    public function testUploadReportsTheErrorOfTheUpload(int $error, string $translationKey): void
    {
        $uploadedFile = $this->uploadedFile($error, 'big.jpg');
        $fileUploader = new FileUploader($this->config(['jpg']), new FileFactory(new Container(), $this->config(['jpg'])));

        $exception = $this->captureException(UploadFailedException::class, fn(): File => $fileUploader->upload($uploadedFile, TESTS_TMP_PATH));

        $this->assertSame($translationKey, $exception->getTranslationKey());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function uploadErrorProvider(): iterable
    {
        yield 'exceeds upload_max_filesize' => [UPLOAD_ERR_INI_SIZE, 'upload.error.size'];
        yield 'exceeds MAX_FILE_SIZE' => [UPLOAD_ERR_FORM_SIZE, 'upload.error.size'];
        yield 'partial upload' => [UPLOAD_ERR_PARTIAL, 'upload.error.partial'];
        yield 'missing temporary directory' => [UPLOAD_ERR_NO_TMP_DIR, 'upload.error.noTemp'];
        yield 'cannot write to disk' => [UPLOAD_ERR_CANT_WRITE, 'upload.error.cannotWrite'];
        yield 'stopped by an extension' => [UPLOAD_ERR_EXTENSION, 'upload.error.phpExtension'];
        yield 'no file' => [UPLOAD_ERR_NO_FILE, 'upload.error.noFile'];
    }

    public function testUploadRejectsAMIMETypeOutsideTheAllowedList(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.bin';
        FileSystem::write($temp, 'binary payload');
        $uploadedFile = $this->uploadedFile(UPLOAD_ERR_OK, 'payload.bin', $temp);
        $fileUploader = new FileUploader($this->config(['jpg']), new FileFactory(new Container(), $this->config(['jpg'])));

        $this->expectException(MimeTypeNotAllowedException::class);
        $this->expectExceptionMessageIsOrContains('Invalid mime type text/plain');
        $fileUploader->upload($uploadedFile, TESTS_TMP_PATH);
    }

    public function testUploadRejectsDestinationsOutsideConfiguredBaseDirectories(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        $uploadedFile = $this->uploadedFile(UPLOAD_ERR_OK, 'payload.txt', $temp);
        $fileUploader = new FileUploader($this->config(['txt'], ['/allowed']), new FileFactory(new Container(), $this->config(['txt'], ['/allowed'])));

        $this->expectException(UploadedFileMoveException::class);
        $this->expectExceptionMessageIsOrContains('Cannot move uploaded file to destination');
        $fileUploader->upload($uploadedFile, '/outside');
    }

    public function testUploadRejectsTraversalOutOfTheBaseDestinations(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/allowed');
        $fileUploader = new FileUploader(
            $this->config(['txt'], [TESTS_TMP_PATH . '/allowed']),
            new FileFactory(new Container(), $this->config(['txt'])),
        );

        $this->expectException(UploadedFileMoveException::class);
        $this->expectExceptionMessageIsOrContains('Cannot move uploaded file to destination');
        $fileUploader->upload($this->movableUpload($temp, 'payload.txt'), TESTS_TMP_PATH . '/allowed/../outside');
    }

    public function testUploadRejectsDirectoriesSharingOnlyAPrefixWithTheBaseDestination(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/allowed-evil');
        $fileUploader = new FileUploader(
            $this->config(['txt'], [TESTS_TMP_PATH . '/allowed']),
            new FileFactory(new Container(), $this->config(['txt'])),
        );

        $this->expectException(UploadedFileMoveException::class);
        $this->expectExceptionMessageIsOrContains('Cannot move uploaded file to destination');
        $fileUploader->upload($this->movableUpload($temp, 'payload.txt'), TESTS_TMP_PATH . '/allowed-evil');
    }

    public function testUploadNormalizesNameChoosesClientExtensionAndReturnsTheFactoryFile(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        $uploaded = $this->createMock(UploadedFile::class);
        $uploaded->method('isUploaded')->willReturn(true);
        $uploaded->method('tempPath')->willReturn($temp);
        $uploaded->method('clientName')->willReturn('My Unsafe Name.TXT');
        $uploaded->expects($this->once())->method('move')->with(TESTS_TMP_PATH, 'renamed-file.txt', true)
            ->willReturnCallback(fn(string $destination, string $name) => FileSystem::write($destination . '/' . $name, 'payload'));
        $file = new File(TESTS_TMP_PATH . '/renamed-file.txt');
        $container = $this->fileFactoryContainer($file);
        $fileFactory = new FileFactory($container, $this->config(['txt'], [TESTS_TMP_PATH]));
        $fileUploader = new FileUploader($this->config(['txt'], [TESTS_TMP_PATH]), $fileFactory);

        $this->assertSame($file, $fileUploader->upload($uploaded, TESTS_TMP_PATH, 'Renamed File', overwrite: true));
    }

    public function testUploadUsesTheMimetypeExtensionWhenTheClientExtensionIsNotAssociated(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        $uploaded = $this->createMock(UploadedFile::class);
        $uploaded->method('isUploaded')->willReturn(true);
        $uploaded->method('tempPath')->willReturn($temp);
        $uploaded->method('clientName')->willReturn('photo.exe');
        $uploaded->expects($this->once())->method('move')->with(TESTS_TMP_PATH, 'photo.txt', false)
            ->willReturnCallback(fn(string $destination, string $name) => FileSystem::write($destination . '/' . $name, 'payload'));
        $file = new File(TESTS_TMP_PATH . '/photo.txt');
        $fileFactory = new FileFactory($this->fileFactoryContainer($file), $this->config(['txt'], [TESTS_TMP_PATH]));

        $this->assertSame($file, new FileUploader($this->config(['txt'], [TESTS_TMP_PATH]), $fileFactory)->upload($uploaded, TESTS_TMP_PATH));
    }

    public function testUploadAcceptsSubdirectoriesOfTheBaseDestinations(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/allowed/nested', recursive: true);
        $file = new File(TESTS_TMP_PATH . '/allowed/nested/payload.txt');
        $fileUploader = new FileUploader(
            $this->config(['txt'], [TESTS_TMP_PATH . '/allowed']),
            new FileFactory($this->fileFactoryContainer($file), $this->config(['txt'])),
        );

        $this->assertSame($file, $fileUploader->upload($this->movableUpload($temp, 'payload.txt'), TESTS_TMP_PATH . '/allowed/nested'));
        $this->assertFileExists(TESTS_TMP_PATH . '/allowed/nested/payload.txt');
    }

    public function testUploadValidatesTheRealContentTypeInsteadOfTheClientOnes(): void
    {
        $temp = TESTS_TMP_PATH . '/image.jpg';
        FileSystem::write($temp, 'this is plain text, not an image');
        $uploadedFile = $this->movableUpload($temp, 'image.jpg');
        $fileUploader = new FileUploader($this->config(['jpg']), new FileFactory(new Container(), $this->config(['jpg'])));

        $this->expectException(MimeTypeNotAllowedException::class);
        $this->expectExceptionMessageIsOrContains('Invalid mime type text/plain');
        $fileUploader->upload($uploadedFile, TESTS_TMP_PATH);
    }

    public function testExplicitAllowedMimeTypesReplaceTheConfiguredOnes(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        $file = new File(TESTS_TMP_PATH . '/payload.txt');
        $uploader = new FileUploader($this->config(['jpg']), new FileFactory($this->fileFactoryContainer($file), $this->config(['jpg'])));

        $this->assertSame($file, $uploader->upload($this->movableUpload($temp, 'payload.txt'), TESTS_TMP_PATH, allowedMimeTypes: ['text/plain']));

        $restricted = new FileUploader($this->config(['txt']), new FileFactory(new Container(), $this->config(['txt'])));

        $this->expectException(MimeTypeNotAllowedException::class);
        $this->expectExceptionMessageIsOrContains('Invalid mime type text/plain');
        $restricted->upload($this->movableUpload($temp, 'payload.txt'), TESTS_TMP_PATH, allowedMimeTypes: ['image/png']);
    }

    public function testUploadRejectsEmptyFilenames(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        $uploaded = $this->createStub(UploadedFile::class);
        $uploaded->method('isUploaded')->willReturn(true);
        $uploaded->method('tempPath')->willReturn($temp);
        $uploaded->method('clientName')->willReturn('!!!.txt');
        $fileFactory = new FileFactory($this->fileFactoryContainer(new File(TESTS_TMP_PATH . '/payload.txt')), $this->config(['txt']));

        $this->expectException(InvalidFileNameException::class);
        $this->expectExceptionMessageIsOrContains('Invalid file name');
        new FileUploader($this->config(['txt']), $fileFactory)->upload($uploaded, TESTS_TMP_PATH);
    }

    public function testUploadedSvgImagesAreSanitized(): void
    {
        $temp = TESTS_TMP_PATH . '/source.svg';
        FileSystem::write($temp, '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16"><script>alert(1)</script><path d="M0 0h16v16H0z" onload="alert(2)"/></svg>');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/uploads');
        $config = $this->config(['svg'], [TESTS_TMP_PATH]);
        $fileUploader = new FileUploader($config, App::instance()->getService(FileFactory::class));

        $file = $fileUploader->upload($this->movableUpload($temp, 'icon.svg'), TESTS_TMP_PATH . '/uploads');

        $this->assertSame(TESTS_TMP_PATH . '/uploads/icon.svg', $file->path());
        $content = FileSystem::read($file->path());
        $this->assertStringContainsString('<path', $content);
        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('onload', $content);
    }

    public function testSvgImagesThatCannotBeSanitizedAreNotUploaded(): void
    {
        $temp = TESTS_TMP_PATH . '/source.svg';
        FileSystem::write($temp, '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "x">]><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><text>&a;</text></svg>');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/uploads');
        $fileUploader = new FileUploader($this->config(['svg'], [TESTS_TMP_PATH]), App::instance()->getService(FileFactory::class));

        $exception = $this->captureException(InvalidSvgException::class, fn() => $fileUploader->upload($this->movableUpload($temp, 'icon.svg'), TESTS_TMP_PATH . '/uploads'));

        $this->assertSame('upload.error.invalidSvg', $exception->getTranslationKey());
        $this->assertFileDoesNotExist(TESTS_TMP_PATH . '/uploads/icon.svg');
    }

    /**
     * @param list<string> $extensions
     */
    #[DataProvider('replacedFileProvider')]
    public function testReplacedFilesPreserveTheirName(string $filename, string $clientName, array $extensions): void
    {
        $temp = TESTS_TMP_PATH . '/upload.tmp';
        FileSystem::write($temp, 'new content');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/files');
        FileSystem::write(TESTS_TMP_PATH . '/files/' . $filename, 'old content');
        $fileFactory = App::instance()->getService(FileFactory::class);
        $fileUploader = new FileUploader($this->config($extensions), $fileFactory);

        $file = $fileUploader->replace($this->movableUpload($temp, $clientName), $fileFactory->make(TESTS_TMP_PATH . '/files/' . $filename));

        $this->assertSame(TESTS_TMP_PATH . '/files/' . $filename, $file->path());
        $this->assertSame('new content', FileSystem::read($file->path()));
        $this->assertSame([$filename], iterator_to_array(FileSystem::listFiles(TESTS_TMP_PATH . '/files'), false));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function replacedFileProvider(): iterable
    {
        yield 'another extension of the same type' => ['notes.text', 'new.txt', ['txt', 'text']];
        yield 'a name that is not a slug' => ['Notes_A.txt', 'new.txt', ['txt']];
    }

    public function testUploadsAndReplacementsDispatchEvents(): void
    {
        $temp = TESTS_TMP_PATH . '/upload.tmp';
        FileSystem::write($temp, 'content');
        $events = new EventDispatcher();
        $dispatched = [];

        foreach (['fileAfterUpload', 'fileAfterReplace'] as $name) {
            $events->on($name, function (FileAfterUploadEvent|FileAfterReplaceEvent $event) use (&$dispatched): void {
                $dispatched[] = [$event->name(), $event->file()->path(), FileSystem::read($event->file()->path())];
            });
        }

        $fileFactory = App::instance()->getService(FileFactory::class);
        $fileUploader = new FileUploader($this->config(['txt']), $fileFactory, $events);

        $file = $fileUploader->upload($this->movableUpload($temp, 'notes.txt'), TESTS_TMP_PATH);
        FileSystem::write($temp, 'new content');
        $fileUploader->replace($this->movableUpload($temp, 'notes.txt'), $file);

        $this->assertSame([
            ['fileAfterUpload', TESTS_TMP_PATH . '/notes.txt', 'content'],
            ['fileAfterReplace', TESTS_TMP_PATH . '/notes.txt', 'new content'],
        ], $dispatched);
    }

    public function testFilesCannotBeReplacedWithFilesOfAnotherType(): void
    {
        $temp = TESTS_TMP_PATH . '/upload.tmp';
        FileSystem::write($temp, '<svg xmlns="http://www.w3.org/2000/svg"/>');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/files');
        FileSystem::write(TESTS_TMP_PATH . '/files/notes.txt', 'old content');
        $fileFactory = App::instance()->getService(FileFactory::class);
        $fileUploader = new FileUploader($this->config(['txt', 'svg']), $fileFactory);

        $exception = $this->captureException(MimeTypeNotAllowedException::class, fn() => $fileUploader->replace($this->movableUpload($temp, 'image.svg'), $fileFactory->make(TESTS_TMP_PATH . '/files/notes.txt')));

        $this->assertSame('upload.error.mimeType', $exception->getTranslationKey());
        $this->assertSame('old content', FileSystem::read(TESTS_TMP_PATH . '/files/notes.txt'));
    }

    public function testUploadedImagesAreEncodedAgainWithTheSystemOptions(): void
    {
        $temp = TESTS_TMP_PATH . '/upload.jpg';
        imagejpeg(imagecreatetruecolor(200, 100), $temp, 100);
        $hash = hash_file('sha256', $temp);
        FileSystem::createDirectory(TESTS_TMP_PATH . '/uploads');
        $config = new Config(['system' => [
            'files' => ['allowedExtensions' => ['jpg'], 'uploads' => ['processImages' => true, 'baseDestinations' => [TESTS_TMP_PATH]]],
        ]], resolved: true);
        $fileUploader = new FileUploader($config, App::instance()->getService(FileFactory::class));

        $file = $fileUploader->upload($this->movableUpload($temp, 'photo.jpg'), TESTS_TMP_PATH . '/uploads');

        $this->assertNotSame($hash, hash_file('sha256', $file->path()));
    }

    public function testImagesOfOtherTypesAreNotEncodedAgain(): void
    {
        $temp = TESTS_TMP_PATH . '/upload.gif';
        imagegif(imagecreatetruecolor(200, 100), $temp);
        $hash = hash_file('sha256', $temp);
        FileSystem::createDirectory(TESTS_TMP_PATH . '/uploads');
        $config = new Config(['system' => [
            'files' => ['allowedExtensions' => ['gif'], 'uploads' => ['processImages' => true, 'baseDestinations' => [TESTS_TMP_PATH]]],
        ]], resolved: true);
        $fileUploader = new FileUploader($config, App::instance()->getService(FileFactory::class));

        $file = $fileUploader->upload($this->movableUpload($temp, 'image.gif'), TESTS_TMP_PATH . '/uploads');

        $this->assertSame($hash, hash_file('sha256', $file->path()));
    }

    public function testTheDestinationDirectoryIsCreatedIfMissing(): void
    {
        $temp = TESTS_TMP_PATH . '/payload.txt';
        FileSystem::write($temp, 'payload');
        $fileFactory = new FileFactory(App::instance()->getService(Container::class), $this->config(['.txt']));

        new FileUploader($this->config(['.txt']), $fileFactory)->upload($this->movableUpload($temp, 'payload.txt'), TESTS_TMP_PATH . '/uploads/new');

        $this->assertFileExists(TESTS_TMP_PATH . '/uploads/new/payload.txt');
    }

    /**
     * @param list<string> $allowedExtensions
     */
    #[DataProvider('uploadedNameProvider')]
    public function testUploadedFilesHaveAnAllowedExtension(string $clientName, string $content, array $allowedExtensions, string $expectedName): void
    {
        $temp = TESTS_TMP_PATH . '/phpA1b2C3';
        FileSystem::write($temp, $content);
        $config = $this->config($allowedExtensions);
        $fileFactory = new FileFactory(App::instance()->getService(Container::class), $config);

        // The destination directory is created if needed
        $file = new FileUploader($config, $fileFactory)->upload($this->movableUpload($temp, $clientName), TESTS_TMP_PATH . '/uploads/new');

        $this->assertSame($expectedName, $file->name());
        $this->assertSame([$expectedName], $fileFactory->makeFromDirectory(TESTS_TMP_PATH . '/uploads/new')->keys());
    }

    /**
     * @return iterable<string, array{string, string, list<string>, string}>
     */
    public static function uploadedNameProvider(): iterable
    {
        $audio = "OggS\0\x02\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\x01\x1e\x01vorbis\0\0\0\0\x02\x44\xac\0\0";

        yield 'type known only from the extension' => ['notes.md', "# Notes\n", ['.md', '.txt'], 'notes.md'];
        yield 'stylesheet' => ['style.css', "a {}\n", ['.css'], 'style.css'];
        yield 'type registered with a prefix' => ['song.flac', "fLaC\0\0\0\x22" . str_repeat("\0", 34), ['.flac'], 'song.flac'];
        yield 'extension of the client' => ['song.ogg', $audio, ['.oga', '.ogg'], 'song.ogg'];
        yield 'another extension of the same type' => ['song.oga', $audio, ['.ogg'], 'song.ogg'];
        yield 'extension which is not allowed' => ['notes.conf', "a = 1\n", ['.txt'], 'notes.txt'];
    }

    public function testContentFilesCannotBeUploadedToThePages(): void
    {
        $temp = TESTS_TMP_PATH . '/phpA1b2C3';
        FileSystem::write($temp, "---\ntitle: Replaced\n---\n");
        $config = new Config(['system' => [
            'files' => ['allowedExtensions' => ['.md'], 'uploads' => ['baseDestinations' => [TESTS_TMP_PATH]]],
            'pages' => ['path' => TESTS_TMP_PATH . '/pages', 'content' => ['extension' => '.md']],
        ]], resolved: true);

        $this->expectException(MimeTypeNotAllowedException::class);
        new FileUploader($config, new FileFactory(new Container(), $config))->upload($this->movableUpload($temp, 'page.md'), TESTS_TMP_PATH . '/pages/about');
    }

    private function movableUpload(string $temp, string $clientName): UploadedFile
    {
        $uploaded = $this->createStub(UploadedFile::class);
        $uploaded->method('isUploaded')->willReturn(true);
        $uploaded->method('tempPath')->willReturn($temp);
        $uploaded->method('clientName')->willReturn($clientName);
        $uploaded->method('move')->willReturnCallback(
            static fn(string $destination, string $name): bool => FileSystem::write(FileSystem::joinPaths($destination, $name), FileSystem::read($temp)),
        );

        return $uploaded;
    }

    /**
     * @param list<string> $destinations
     * @param list<string> $extensions
     */
    private function config(array $extensions, array $destinations = [TESTS_TMP_PATH]): Config
    {
        return new Config(['system' => [
            'files' => [
                'allowedExtensions' => $extensions,
                'metadataExtension' => '.meta.yaml',
                'uploads'           => ['processImages' => false, 'baseDestinations' => $destinations],
            ],
            'pages' => ['path' => TESTS_TMP_PATH . '/pages', 'content' => ['extension' => '.md']],
        ]], resolved: true);
    }

    private function uploadedFile(int $error, string $name, ?string $tempPath = null): UploadedFile
    {
        return new UploadedFile('upload', [
            'name'      => $name,
            'full_path' => $name,
            'type'      => 'text/plain',
            'tmp_name'  => $tempPath ?? TESTS_TMP_PATH . '/missing',
            'error'     => (string) $error,
            'size'      => '0',
        ]);
    }

    private function fileFactoryContainer(File $file): Container
    {
        $container = $this->createStub(Container::class);
        $container->method('build')->willReturn($file);
        return $container;
    }
}
