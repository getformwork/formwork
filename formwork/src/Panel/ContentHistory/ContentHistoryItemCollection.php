<?php

namespace Formwork\Panel\ContentHistory;

use Formwork\Collections\AbstractCollection;

/**
 * @extends AbstractCollection<ContentHistoryItem>
 */
class ContentHistoryItemCollection extends AbstractCollection
{
    protected bool $associative = false;

    protected ?string $dataType = ContentHistoryItem::class;

    protected bool $mutable = true;
}
