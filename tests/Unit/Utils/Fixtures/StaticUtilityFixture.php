<?php

namespace Formwork\Tests\Unit\Utils\Fixtures;

use Formwork\Utils\StaticClass;

final class StaticUtilityFixture
{
    use StaticClass;

    public static function double(int $value): int
    {
        return $value * 2;
    }
}
