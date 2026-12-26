<?php

namespace Formwork\Tests\Unit\Collections\Fixtures;

use Formwork\Collections\Attributes\Collection;

#[Collection(associative: true)]
class NamedNumberCollection extends NumberCollection {}
