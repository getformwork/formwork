<?php

namespace Formwork\Tests\Unit\Collections\Fixtures;

use Formwork\Collections\Attributes\Collection;

#[Collection(dataType: 'mixed', mutable: false)]
class ImmutableMixedCollection extends NamedNumberCollection {}
