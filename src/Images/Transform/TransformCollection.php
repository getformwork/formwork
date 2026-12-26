<?php

namespace Formwork\Images\Transform;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * @extends AbstractCollection<AbstractTransform>
 */
#[Collection(dataType: AbstractTransform::class, mutable: true)]
class TransformCollection extends AbstractCollection
{
    public function getSpecifier(): string
    {
        return implode('|', $this->everyItem()->getSpecifier()->values());
    }
}
