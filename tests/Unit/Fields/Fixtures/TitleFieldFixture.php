<?php

namespace Formwork\Tests\Unit\Fields\Fixtures;

use Formwork\Fields\Types\TextField;

class TitleFieldFixture extends TextField
{
    protected function defaults(): array
    {
        return [...parent::defaults(), 'default' => 'Untitled'];
    }
}
