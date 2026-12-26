<?php

namespace Formwork\Content;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Items of the same content type by id
 *
 * @since 3.0.0
 *
 * @extends AbstractCollection<Item>
 */
#[Collection(dataType: Item::class, associative: true)]
class ItemCollection extends AbstractCollection {}
