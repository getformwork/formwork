<?php

namespace Formwork\Content\Store;

use Formwork\Tests\Clock;

function time(): int
{
    return Clock::time();
}
