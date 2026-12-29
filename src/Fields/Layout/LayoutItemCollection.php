<?php

namespace Formwork\Fields\Layout;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Translations\Translations;
use Formwork\Utils\Arr;

/**
 * Groups the sections or the tabs of a layout by name
 *
 * @extends AbstractCollection<LayoutItem>
 *
 * @since 3.0.0
 */
#[Collection(dataType: LayoutItem::class, associative: true)]
class LayoutItemCollection extends AbstractCollection
{
    /**
     * @param array<string, array<string, mixed>> $items
     */
    public function __construct(array $items, Translations $translations)
    {
        parent::__construct(Arr::map($items, fn(array $item, string $name) => new LayoutItem(['name' => $name, ...$item], $translations)));
    }
}
