<?php

namespace Formwork\Tests\Unit\Content\Fixtures;

use Formwork\Data\Attributes\Getter;

class UninitializedModelFixture extends ModelFixture
{
    #[Getter]
    public string $uninitialized;
}
