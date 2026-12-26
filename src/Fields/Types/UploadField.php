<?php

namespace Formwork\Fields\Types;

use Formwork\Config\Config;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Files\FileCollection;
use Formwork\Http\Files\UploadedFile;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;
use Formwork\Utils\MimeType;

/**
 * Handles the upload of one or multiple files
 *
 * @since 3.0.0
 */
class UploadField extends Field
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        protected Config $config,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
    }

    /**
     * Return the accepted MIME types for the field
     *
     * @return array<array-key, string>
     */
    public function acceptMimeTypes(): array
    {
        $accept = $this->get('accept', $this->allowedExtensions());

        if (is_string($accept)) {
            $accept = preg_split('/\s*,\s*/', $accept, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        }

        return Arr::map($accept, MimeType::fromExtension(...));
    }

    /**
     * Return the collection of files associated with the field
     */
    public function collection(): FileCollection
    {
        return $this->get('collection') ?? new FileCollection();
    }

    /**
     * Return whether the field is set to auto-upload files
     */
    public function autoUpload(): bool
    {
        return $this->is('autoUpload');
    }

    /**
     * Return whether the field accepts multiple files
     */
    public function isMultiple(): bool
    {
        return $this->is('multiple');
    }

    /**
     * Return the destination path for uploaded files
     */
    public function destination(): ?string
    {
        return $this->get('destination');
    }

    /**
     * Return whether the field allows overwriting existing files
     */
    public function overwrite(): bool
    {
        return $this->is('overwrite');
    }

    /**
     * Return the filename for the uploaded file
     *
     * This is only applicable when the field does not allow multiple files.
     */
    public function filename(): ?string
    {
        return $this->get('filename');
    }

    /**
     * If the value does not contain `UploadedFile` instances, discard it
     */
    protected function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return $value;
        }

        return is_array($value) && array_any($value, static fn($file): bool => $file instanceof UploadedFile) ? $value : null;
    }

    /**
     * @return array<array-key, UploadedFile>|UploadedFile|null
     */
    protected function validateValue(mixed $value): UploadedFile|array|null
    {
        if (Constraint::isEmpty($value)) {
            return null;
        }

        $allowedMimeTypes = Arr::map($this->allowedExtensions(), MimeType::fromExtension(...));

        if (($unallowedMimeTypes = array_diff($this->acceptMimeTypes(), $allowedMimeTypes)) !== []) {
            throw new ValidationException(sprintf('Invalid accept attribute for field "%s" of type "%s". Found unallowed MIME types: %s', $this->name(), $this->type(), implode(', ', $unallowedMimeTypes)));
        }

        if (!$this->isMultiple()) {
            if (!$value instanceof UploadedFile) {
                throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s". Expected an instance of %s', $this->name(), $this->type(), UploadedFile::class));
            }

            return $value->isEmpty() ? $this->withoutFiles() : $value;
        }

        if (!is_array($value)) {
            throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s". Expected an array of %s', $this->name(), $this->type(), UploadedFile::class));
        }

        if ($this->filename() !== null) {
            throw new ValidationException(sprintf('Field "%s" of type "%s" cannot have a filename set when multiple files are allowed', $this->name(), $this->type()));
        }

        $value = Arr::filter($value, function ($file): bool {
            if (!$file instanceof UploadedFile) {
                throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s". Expected an instance of %s', $this->name(), $this->type(), UploadedFile::class));
            }

            return $file->isUploaded();
        });

        return $value === [] ? $this->withoutFiles() : $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion'],
        ];
    }

    /**
     * Return the value of the field when no file has been uploaded
     *
     * @throws ValidationException If the field is required
     */
    private function withoutFiles(): null
    {
        if ($this->isRequired()) {
            throw $this->missingValue();
        }

        return null;
    }

    /**
     * Return the extensions allowed by the configuration
     *
     * @return array<array-key, string>
     */
    private function allowedExtensions(): array
    {
        return $this->config->getArray('system.files.allowedExtensions', []);
    }
}
