<?php

namespace Formwork\Pages;

use Formwork\Tests\Clock;

function time(): int
{
    return Clock::time();
}
