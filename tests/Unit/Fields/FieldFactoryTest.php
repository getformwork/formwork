<?php

namespace Formwork\Tests\Unit\Fields;

use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Fields\Types\TextField;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Fields\Fixtures\CountedFieldFixture;
use Formwork\Tests\Unit\Fields\Fixtures\TitleFieldFixture;
use Formwork\Tests\Unit\Schemes\BuildsSchemes;
use Formwork\Tests\UsesTempDirectory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(FieldFactory::class)]
#[UsesTempDirectory]
final class FieldFactoryTest extends TestCase
{
    use BuildsSchemes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchemes();
    }

    public function testFieldIsCreatedWithNameAndData(): void
    {
        $field = $this->fieldFactory->make('title', ['type' => 'text', 'label' => 'Title', 'required' => true]);

        $this->assertSame('title', $field->name());
        $this->assertSame('text', $field->type());
        $this->assertSame('Title', $field->label());
        $this->assertTrue($field->isRequired());
    }

    public function testParentCollectionIsPassedToTheField(): void
    {
        $fieldCollection = new FieldCollection();

        $this->assertSame($fieldCollection, $this->fieldFactory->make('title', ['type' => 'text'], $fieldCollection)->parent());
        $this->assertNull($this->fieldFactory->make('title', ['type' => 'text'])->parent());
    }

    public function testFieldReceivesTheCurrentTranslation(): void
    {
        $this->translations->setCurrent('it');

        $field = $this->fieldFactory->make('title', ['type' => 'text', 'label' => '{{greeting}}']);

        $this->assertSame('Ciao', $field->label());
    }

    public function testFieldFollowsTheCurrentTranslationAfterItIsCreated(): void
    {
        $field = $this->fieldFactory->make('title', ['type' => 'text', 'label' => '{{greeting}}']);

        $this->translations->setCurrent('it');

        $this->assertSame('Ciao', $field->label());
    }

    public function testDefaultValueComesFromTheType(): void
    {
        $this->assertSame('Untitled', $this->fieldFactory->make('title', ['type' => 'title'])->value());
    }

    public function testExplicitDefaultWinsOverTheType(): void
    {
        $this->assertSame('Mine', $this->fieldFactory->make('title', ['type' => 'title', 'default' => 'Mine'])->value());
    }

    public function testExplicitNullDefaultIsPreserved(): void
    {
        $field = $this->fieldFactory->make('title', ['type' => 'title', 'default' => null]);

        $this->assertNull($field->value());
    }

    public function testTranslatableKeysComeFromTheTypeUnlessGiven(): void
    {
        $data = ['type' => 'counted', 'label' => '{{greeting}}', 'placeholder' => '{{greeting}}'];

        $field = $this->fieldFactory->make('t', $data);
        $given = $this->fieldFactory->make('t', [...$data, 'translate' => ['placeholder']]);

        $this->assertSame(['Hello', '{{greeting}}'], [$field->label(), $field->placeholder()]);
        $this->assertSame(['{{greeting}}', 'Hello'], [$given->label(), $given->placeholder()]);
    }

    public function testFieldsAreInstancesOfTheClassOfTheirType(): void
    {
        $this->assertInstanceOf(TextField::class, $this->fieldFactory->make('t', ['type' => 'text']));
        $this->assertInstanceOf(TitleFieldFixture::class, $this->fieldFactory->make('t', ['type' => 'title']));
    }

    public function testMissingTypesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Field type "no-such-type" does not exist');

        $this->fieldFactory->make('t', ['type' => 'no-such-type']);
    }

    public function testSupportedFieldsHaveAnExistingTypeAlsoForTheirItems(): void
    {
        $this->assertTrue($this->fieldFactory->supports('t', ['type' => 'text']));
        $this->assertFalse($this->fieldFactory->supports('t', ['type' => 'no-such-type']));
        $this->assertTrue($this->fieldFactory->supports('t', ['type' => 'array', 'items' => ['type' => 'text']]));
        $this->assertFalse($this->fieldFactory->supports('t', ['type' => 'array', 'items' => ['type' => 'no-such-type']]));
    }

    public function testFieldsWithoutATypeAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Field "t" must have a type');

        $this->fieldFactory->make('t', ['label' => 'T']);
    }

    public function testConstructorsReceiveContainerServices(): void
    {
        $field = $this->fieldFactory->make('t', ['type' => 'counted']);

        $this->assertInstanceOf(CountedFieldFixture::class, $field);
        $this->assertSame($this->translations, $field->service);
        $this->assertSame('Counted', $field->value());
    }

    public function testFieldsCreatedByTheSameFactoryAreIndependent(): void
    {
        $field = $this->fieldFactory->make('a', ['type' => 'text', 'value' => 'one']);
        $second = $this->fieldFactory->make('b', ['type' => 'text']);

        $field->set('value', 'changed');

        $this->assertSame('', $second->value());
    }
}
