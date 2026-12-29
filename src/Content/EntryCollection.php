<?php

namespace Formwork\Content;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Groups the entries of a content type by ID
 *
 * @since 3.0.0
 *
 * @extends AbstractCollection<Entry>
 */
#[Collection(dataType: Entry::class, associative: true)]
class EntryCollection extends AbstractCollection {}
