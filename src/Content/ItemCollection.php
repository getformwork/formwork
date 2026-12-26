<?php

namespace Formwork\Content;

use Formwork\Collections\AbstractCollection;

/**
 * Items of the same content type by id
 *
 * @since 3.0.0
 *
 * @extends AbstractCollection<Item>
 */
class ItemCollection extends AbstractCollection
{
    protected bool $associative = true;

    protected ?string $dataType = Item::class;
}
