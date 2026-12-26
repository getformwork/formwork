<?php

namespace Formwork\Fields\Layout;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Translations\Translations;
use Formwork\Utils\Arr;

/**
 * Groups the sections of a layout by name
 *
 * @extends AbstractCollection<Section>
 */
#[Collection(dataType: Section::class, associative: true)]
class SectionCollection extends AbstractCollection
{
    /**
     * @param array<string, array<string, mixed>> $sections
     */
    public function __construct(array $sections, Translations $translations)
    {
        parent::__construct(Arr::map($sections, fn(array $section, string $name) => new Section(['name' => $name, ...$section], $translations)));
    }
}
