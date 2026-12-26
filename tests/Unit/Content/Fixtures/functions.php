<?php

namespace Formwork\Content;

use Formwork\Tests\Clock;

function time(): int
{
    return Clock::time();
}
