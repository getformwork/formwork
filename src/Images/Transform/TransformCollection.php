<?php

namespace Formwork\Images\Transform;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Collection of the transforms to apply to an image
 *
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
