<?php

namespace Formwork\Http;

use Formwork\Http\Files\UploadedFile;
use Formwork\Utils\Arr;

/**
 * Gives access to the files uploaded with the current request
 */
class FilesData extends RequestData
{
    /**
     * Return whether all uploaded files are empty
     */
    public function isEmpty(): bool
    {
        if (parent::isEmpty()) {
            return true;
        }
        return array_all($this->getAll(), fn(UploadedFile $uploadedFile) => $uploadedFile->isEmpty());
    }

    /**
     * Get all uploaded files
     *
     * @return array<UploadedFile>
     */
    public function getAll(): array
    {
        return Arr::flatten($this->data);
    }
}
