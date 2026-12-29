<?php

namespace Formwork\Pages\Store;

use Formwork\Tests\Clock;

function time(): int
{
    return Clock::time();
}
