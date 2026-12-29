<?php

namespace Formwork\Assets;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Groups assets together and filters stylesheets, scripts and images
 *
 * @extends AbstractCollection<Asset>
 */
#[Collection(dataType: Asset::class, associative: true, mutable: true)]
class AssetCollection extends AbstractCollection
{
    /**
     * Get the stylesheets from the collection
     */
    public function stylesheets(): static
    {
        return $this->filter(function (Asset $asset) {
            return $asset->mimeType() === 'text/css';
        });
    }

    /**
     * Get the scripts from the collection
     */
    public function scripts(): static
    {
        return $this->filter(function (Asset $asset) {
            return $asset->mimeType() === 'text/javascript';
        });
    }

    /**
     * Get the images from the collection
     */
    public function images(): static
    {
        return $this->filter(function (Asset $asset) {
            return str_starts_with($asset->mimeType(), 'image/');
        });
    }
}
