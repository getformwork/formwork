<?php

namespace Formwork\Fields\Layout;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Translations\Translations;
use Formwork\Utils\Arr;

/**
 * Groups the tabs of a layout by name
 *
 * @extends AbstractCollection<Tab>
 */
#[Collection(dataType: Tab::class, associative: true)]
class TabCollection extends AbstractCollection
{
    /**
     * @param array<string, array<string, mixed>> $tabs
     */
    public function __construct(array $tabs, Translations $translations)
    {
        parent::__construct(Arr::map($tabs, fn(array $tab, string $name) => new Tab(['name' => $name, ...$tab], $translations)));
    }
}
