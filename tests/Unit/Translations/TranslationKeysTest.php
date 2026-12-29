<?php

namespace Formwork\Tests\Unit\Translations;

use Formwork\Tests\TestCase;
use Formwork\Translations\Translation;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Translation::class)]
final class TranslationKeysTest extends TestCase
{
    use ChecksTranslationKeys;

    protected static function sourcePaths(): array
    {
        $root = dirname(__DIR__, 3);

        return ["{$root}/src", "{$root}/views", "{$root}/config"];
    }

    protected static function translationFiles(): array
    {
        return [dirname(__DIR__, 3) . '/translations/en.yaml'];
    }
}
