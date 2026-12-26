<?php

namespace Formwork\Content;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Groups the items of a content type by ID
 *
 * @since 3.0.0
 *
 * @extends AbstractCollection<Item>
 */
#[Collection(dataType: Item::class, associative: true)]
class ItemCollection extends AbstractCollection {}
