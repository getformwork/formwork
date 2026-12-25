<?php

namespace Formwork\Tests\Unit\Fields;

use Formwork\Fields\FieldTypes;
use Formwork\Fields\Types\TextField;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Fields\Fixtures\TitleFieldFixture;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

#[CoversClass(FieldTypes::class)]
final class FieldTypesRegistryTest extends TestCase
{
    public function testTypesCanBeAddedAndReplaced(): void
    {
        $fieldTypes = new FieldTypes();

        $this->assertFalse($fieldTypes->has('title'));
        $this->assertSame(TextField::class, $fieldTypes->get('text'));

        $fieldTypes->add('title', TitleFieldFixture::class);
        $fieldTypes->add('text', TitleFieldFixture::class);

        $this->assertTrue($fieldTypes->has('title'));
        $this->assertSame(TitleFieldFixture::class, $fieldTypes->get('title'));
        $this->assertSame(TitleFieldFixture::class, $fieldTypes->get('text'));
    }

    public function testClassesThatAreNotFieldsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('must extend');

        // @phpstan-ignore argument.type
        new FieldTypes()->add('title', stdClass::class);
    }

    public function testMissingTypesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Field type "missing" does not exist');

        new FieldTypes()->get('missing');
    }
}
