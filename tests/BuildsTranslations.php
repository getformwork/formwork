<?php

namespace Formwork\Tests;

use Formwork\Translations\Translation;
use Formwork\Translations\Translations;
use PHPUnit\Framework\TestCase;

/**
 * Creates translations from their language strings
 *
 * @mixin TestCase
 */
trait BuildsTranslations
{
    /**
     * Return the translations whose current one has the given language strings
     *
     * @param array<string, list<string>|string> $strings
     */
    protected function translationsWith(array $strings): Translations
    {
        $translations = $this->createStub(Translations::class);
        $translations->method('getCurrent')->willReturn(new Translation('en', $strings));

        return $translations;
    }
}
