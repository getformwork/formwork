<?php

namespace Formwork\Tests\Unit\Fields;

use Formwork\App;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Fields\Types\FileField;
use Formwork\Fields\Types\FilesField;
use Formwork\Fields\Types\ImageField;
use Formwork\Fields\Types\ImagesField;
use Formwork\Fields\Types\MarkdownField;
use Formwork\Fields\Types\Traits\ModelFiles;
use Formwork\Fields\Types\Traits\ModelImages;
use Formwork\Fields\Values\MarkdownValue;
use Formwork\Files\FileCollection;
use Formwork\Images\Image;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Pages\BuildsPages;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Checks the fields which depend on the files of a page
 */
#[CoversClass(FileField::class)]
#[CoversClass(FilesField::class)]
#[CoversClass(ImageField::class)]
#[CoversClass(ImagesField::class)]
#[CoversClass(MarkdownField::class)]
#[CoversClass(MarkdownValue::class)]
#[CoversTrait(ModelFiles::class)]
#[CoversTrait(ModelImages::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class FileFieldsTest extends TestCase
{
    use BuildsPages;

    /**
     * @var array<string>
     */
    private array $allowedExtensions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $config = App::instance()->config();
        $this->allowedExtensions = $config->getArray('system.files.allowedExtensions');
        $config->set('system.files.allowedExtensions', ['.pdf', '.png', '.txt']);
    }

    protected function tearDown(): void
    {
        App::instance()->config()->set('system.files.allowedExtensions', $this->allowedExtensions);
        parent::tearDown();
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $expected Icons of the options by file name
     */
    #[DataProvider('optionsProvider')]
    public function testOptionsAreTheFilesOfThePage(array $data, array $expected): void
    {
        $field = $this->field($data);
        $this->assertTrue($field instanceof FileField || $field instanceof FilesField);

        $options = array_column($field->options(), null, 'value');
        ksort($options);

        $this->assertSame($expected, array_map(static fn(array $option): string => $option['icon'], $options));

        foreach ($options as $name => $option) {
            // Only images have a thumbnail
            $this->assertSame($name === 'photo.png', $option['thumb'] !== null, $name);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function optionsProvider(): iterable
    {
        foreach (['file', 'files'] as $type) {
            yield "{$type}: all the files" => [['type' => $type], ['document.pdf' => 'file-pdf', 'notes.txt' => 'file-text', 'photo.png' => 'file-image']];
            yield "{$type}: a type of file" => [['type' => $type, 'fileType' => 'pdf'], ['document.pdf' => 'file-pdf']];
            yield "{$type}: some types of files" => [['type' => $type, 'fileType' => ['pdf', 'image']], ['document.pdf' => 'file-pdf', 'photo.png' => 'file-image']];
        }

        foreach (['image', 'images'] as $type) {
            yield "{$type}: only the images" => [['type' => $type], ['photo.png' => 'image']];
        }
    }

    public function testImageFieldsGiveOnlyTheImagesOfThePage(): void
    {
        foreach (['image', 'images'] as $type) {
            $field = $this->field(['type' => $type]);
            $this->assertTrue($field instanceof ImageField || $field instanceof ImagesField);
            $this->assertSame(['photo.png'], $field->images()->keys());
        }
    }

    public function testValuesAreTheFilesOfThePage(): void
    {
        $field = $this->field(['type' => 'image', 'value' => 'photo.png']);
        $this->assertInstanceOf(Image::class, $field->toValue());

        $field = $this->field(['type' => 'files', 'value' => ['document.pdf', 'missing.pdf']]);
        $this->assertInstanceOf(FileCollection::class, $field->toValue());
        $this->assertSame(['document.pdf'], $field->toValue()->keys());
    }

    public function testFilesKeepTheOrderInWhichTheyAreSelected(): void
    {
        $field = $this->field(['type' => 'files', 'value' => ['photo.png', 'document.pdf', 'notes.txt']]);
        $this->assertInstanceOf(FileCollection::class, $field->toValue());
        $this->assertSame(['photo.png', 'document.pdf', 'notes.txt'], $field->toValue()->keys());
    }

    public function testLinksInMarkdownAreRelativeToThePageWhichContainsThem(): void
    {
        $value = '[Notes](notes.txt) [Next](../next/)';

        $field = $this->field(['type' => 'markdown', 'value' => $value]);
        $this->assertInstanceOf(MarkdownValue::class, $field->toValue());

        $html = $field->toValue()->toHtml();
        $this->assertStringContainsString('/gallery/notes.txt', $html);
        $this->assertStringContainsString('/next/"', $html);
        $this->assertStringNotContainsString('/gallery/next/', $html);

        // The page which is visited does not matter
        App::instance()->site()->setCurrentPage(App::instance()->site()->content('pages')->find('/about/') ?? $this->fail());
        $this->assertSame($html, $field->toValue()->toHtml());
    }

    public function testFilesCannotBeSelectedWithoutAPage(): void
    {
        $field = App::instance()->getService(FieldFactory::class)->make('field', ['type' => 'file'], new FieldCollection());
        $this->assertInstanceOf(FileField::class, $field);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Field "field" of type "file" must have a model');

        $field->options();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function field(array $data): Field
    {
        $pages = $this->pagesFromFiles([
            'gallery/page.md'      => "---\ntitle: Gallery\n---\n",
            'gallery/document.pdf' => "%PDF-1.4\n",
            'gallery/notes.txt'    => 'Notes',
            'gallery/photo.png'    => FileSystem::read(dirname(__DIR__) . '/Images/Fixtures/image.png'),
        ]);

        $fieldCollection = new FieldCollection();
        $fieldCollection->setModel($this->pageAt($pages, '/gallery/'));

        return App::instance()->getService(FieldFactory::class)->make('field', $data, $fieldCollection);
    }
}
