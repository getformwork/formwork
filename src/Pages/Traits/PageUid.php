<?php

namespace Formwork\Pages\Traits;

use Formwork\Data\Attributes\Getter;
use Formwork\Utils\Str;

/**
 * Generates the unique identifier of a page
 */
trait PageUid
{
    /**
     * Page uid (unique identifier)
     *
     * @final
     */
    protected string $uid;

    /**
     * Get the page path relative to the content path
     */
    abstract public function relativePath(): ?string;

    /**
     * Get the page unique identifier
     */
    #[Getter]
    public function uid(): string
    {
        if (isset($this->uid)) {
            return $this->uid;
        }

        $id = $this->relativePath() ?: spl_object_hash($this);

        return $this->uid = Str::chunk(substr(hash('sha256', (string) $id), 0, 32), 8, '-');
    }
}
