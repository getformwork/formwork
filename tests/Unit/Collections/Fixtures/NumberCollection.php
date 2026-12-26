<?php

namespace Formwork\Tests\Unit\Collections\Fixtures;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * @extends AbstractCollection<int>
 */
#[Collection(dataType: 'int', mutable: true)]
class NumberCollection extends AbstractCollection {}
