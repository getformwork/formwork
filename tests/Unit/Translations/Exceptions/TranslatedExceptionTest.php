<?php

namespace Formwork\Tests\Unit\Translations\Exceptions;

use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Translations\Exceptions\Fixtures\TranslatedExceptionFixture;
use Formwork\Translations\Exceptions\TranslatedException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(TranslatedException::class)]
final class TranslatedExceptionTest extends TestCase
{
    public function testMessageAndLanguageStringAreExposed(): void
    {
        $translatedException = new TranslatedExceptionFixture('Cannot save the page', 'panel.pages.error.cannotSave');

        $this->assertSame('Cannot save the page', $translatedException->getMessage());
        $this->assertSame('panel.pages.error.cannotSave', $translatedException->getLanguageString());
    }

    public function testCodeAndPreviousExceptionArePreserved(): void
    {
        $invalidArgumentException = new InvalidArgumentException('cause');

        $translatedException = new TranslatedExceptionFixture('message', 'language.string', 42, $invalidArgumentException);

        $this->assertSame(42, $translatedException->getCode());
        $this->assertSame($invalidArgumentException, $translatedException->getPrevious());
    }

    public function testLanguageStringIsNotPartOfTheMessage(): void
    {
        $translatedException = new TranslatedExceptionFixture('English message', 'language.string');

        $this->assertStringNotContainsString('language.string', $translatedException->getMessage());
        $this->assertStringNotContainsString('language.string', $translatedException->getTraceAsString());
    }

    public function testEmptyLanguageStringsAreAllowed(): void
    {
        $this->assertSame('', new TranslatedExceptionFixture('message', '')->getLanguageString());
    }
}
