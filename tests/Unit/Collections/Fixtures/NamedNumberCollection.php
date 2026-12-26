<?php

namespace Formwork\Tests\Unit\Collections\Fixtures;

use Formwork\Collections\Attributes\Collection;

#[Collection(dataType: 'int', associative: true)]
class NamedNumberCollection extends NumberCollection {}
