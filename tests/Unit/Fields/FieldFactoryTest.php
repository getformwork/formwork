<?php

namespace Formwork\Tests\Unit\Fields;

use Formwork\Fields\Exceptions\RecursionException;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Schemes\BuildsSchemes;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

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

    public function testDefaultValueComesFromTheTypeConfig(): void
    {
        $this->assertSame('Untitled', $this->fieldFactory->make('title', ['type' => 'title'])->value());
    }

    public function testExplicitDefaultWinsOverTheTypeConfig(): void
    {
        $this->assertSame('Mine', $this->fieldFactory->make('title', ['type' => 'title', 'default' => 'Mine'])->value());
    }

    public function testExplicitNullDefaultIsPreserved(): void
    {
        $field = $this->fieldFactory->make('title', ['type' => 'title', 'default' => null]);

        $this->assertNull($field->value());
    }

    public function testMethodsComeFromTheTypeConfig(): void
    {
        $field = $this->fieldFactory->make('t', ['type' => 'text', 'value' => 'abc']);

        $this->assertTrue($field->hasMethod('upper'));
        $this->assertSame('ABC', $field->upper());
    }

    public function testMethodsAreInheritedThroughTheExtensionChain(): void
    {
        $field = $this->fieldFactory->make('t', ['type' => 'headline', 'value' => 'abc']);

        $this->assertTrue($field->hasMethod('shout'), 'Inherited from title');
        $this->assertSame('abc!', $field->shout());
        $this->assertSame('HEADLINE', $field->upper(), 'headline overrides the method defined by text');
    }

    public function testDefaultsAreInheritedThroughTheExtensionChain(): void
    {
        $this->assertSame('Untitled', $this->fieldFactory->make('t', ['type' => 'headline'])->value());
    }

    public function testTranslatableKeysComeFromTheTypeConfigUnlessGiven(): void
    {
        FileSystem::write($this->fieldsPath . '/translated.php', "<?php\nreturn function () {\n    return ['translate' => ['label']];\n};\n");
        $data = ['type' => 'translated', 'label' => '{{greeting}}', 'placeholder' => '{{greeting}}'];

        $field = $this->fieldFactory->make('t', $data);
        $given = $this->fieldFactory->make('t', [...$data, 'translate' => ['placeholder']]);

        $this->assertSame(['Hello', '{{greeting}}'], [$field->label(), $field->placeholder()]);
        $this->assertSame(['{{greeting}}', 'Hello'], [$given->label(), $given->placeholder()]);
    }

    public function testTypeWithoutConfigFileProducesAPlainField(): void
    {
        $field = $this->fieldFactory->make('t', ['type' => 'no-such-type', 'value' => 'x']);

        $this->assertSame('x', $field->value());
        $this->assertFalse($field->hasMethod('upper'));
    }

    public function testExtendingAMissingTypeIsRejected(): void
    {
        FileSystem::write($this->fieldsPath . '/orphan.php', "<?php\nreturn fn() => ['extend' => 'does-not-exist'];\n");

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Field type "does-not-exist" does not exist');

        $this->fieldFactory->make('t', ['type' => 'orphan']);
    }

    public function testConfigCallbacksReceiveContainerServices(): void
    {
        FileSystem::write($this->fieldsPath . '/injected.php', "<?php\nreturn fn(\\Formwork\\Translations\\Translations \$translations) => ['default' => \$translations->getCurrent()->code()];\n");

        $this->assertSame('en', $this->fieldFactory->make('t', ['type' => 'injected'])->value());
    }

    public function testFieldsCreatedByTheSameFactoryAreIndependent(): void
    {
        $field = $this->fieldFactory->make('a', ['type' => 'text', 'value' => 'one']);
        $second = $this->fieldFactory->make('b', ['type' => 'text']);

        $field->set('value', 'changed');

        $this->assertSame('', $second->value());
    }

    #[RunInSeparateProcess]
    public function testCircularTypeExtensionIsDetectedInsteadOfLoopingForever(): void
    {
        set_time_limit(3);

        $this->expectException(RecursionException::class);

        $this->fieldFactory->make('t', ['type' => 'loop-a']);
    }
}
