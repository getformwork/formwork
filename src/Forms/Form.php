<?php

namespace Formwork\Forms;

use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\Types\UploadField;
use Formwork\Files\File;
use Formwork\Files\FileUploader;
use Formwork\Http\Request;
use Formwork\Http\RequestMethod;
use Formwork\Http\ResponseStatus;
use Formwork\Utils\Arr;
use LogicException;

/**
 * Processes and validates the data submitted through a form
 *
 * @since 2.3.0
 */
class Form
{
    private bool $submitted = false;

    private bool $valid = false;

    /**
     * @var array<File>
     */
    private array $uploadedFiles = [];

    private ?string $defaultUploadsDestination = null;

    private FormData $formData;

    public function __construct(
        private readonly string $name,
        private readonly FieldCollection $fields,
        private readonly FileUploader $fileUploader,
    ) {}

    /**
     * Process the form submission from the given request. The query string is ignored
     *
     * Disabled fields always keep their value and are not in the form data. The same applies to the fields which
     * the form does not display, because they are not visible or not in the layout, if they are missing from the request
     *
     * @param bool $uploadFiles Whether to process file uploads
     */
    public function processRequest(Request $request, bool $uploadFiles = true): static
    {
        if ($this->submitted) {
            throw new LogicException(sprintf('Form "%s" has already been processed.', $this->name));
        }

        if ($request->method() === RequestMethod::POST) {
            $this->submitted = true;

            $data = Arr::extend($request->input()->toArray(), $request->files()->toArray());

            $fields = $this->fields->filter(fn(Field $field): bool => !$field->isDisabled()
                && ($this->isDisplayed($field) || Arr::has($data, $field->name())));

            // Displayed fields missing from the request are empty, like the checkboxes which are not checked
            foreach ($fields as $field) {
                $field->set('value', Arr::get($data, $field->name()));
            }

            // Validate all fields
            $this->valid = $fields->isValid();

            // Process uploads only if validation passed
            if ($this->valid && $uploadFiles) {
                $this->processUploads($fields);
            }

            // Set form data (must be done after validation and uploads)
            $this->formData = new FormData($fields
                ->filter(static fn(Field $field): bool => !$field instanceof UploadField)
                ->extract('value'));
        }

        return $this;
    }

    /**
     * Set the default destination of upload fields
     */
    public function setDefaultUploadsDestination(?string $path): static
    {
        $this->defaultUploadsDestination = $path;
        return $this;
    }

    /**
     * Get the form data
     */
    public function data(): FormData
    {
        if (!$this->submitted) {
            throw new LogicException(sprintf('Form "%s" has not been submitted yet.', $this->name));
        }

        return $this->formData;
    }

    /**
     * Check if the form was submitted
     */
    public function isSubmitted(): bool
    {
        return $this->submitted;
    }

    /**
     * Check if the form is valid (only meaningful after submission)
     */
    public function isValid(): bool
    {
        return $this->valid;
    }

    /**
     * Get the appropriate HTTP response status based on form validity
     */
    public function getResponseStatus(): ResponseStatus
    {
        return $this->valid || !$this->submitted
            ? ResponseStatus::OK
            : ResponseStatus::UnprocessableEntity;
    }

    /**
     * Get the form name
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Get the field collection
     */
    public function fields(): FieldCollection
    {
        return $this->fields;
    }

    /**
     * Get the uploaded files
     *
     * @return array<File>
     */
    public function uploadedFiles(): array
    {
        if (!$this->submitted) {
            throw new LogicException(sprintf('Form "%s" has not been submitted yet.', $this->name));
        }
        return $this->uploadedFiles;
    }

    /**
     * Check if a field is visible and in the layout, if there is one
     */
    private function isDisplayed(Field $field): bool
    {
        return $field->isVisible() && ($this->fields->layout()?->hasField($field->name()) ?? true);
    }

    /**
     * Handle the uploads of the given upload fields
     */
    private function processUploads(FieldCollection $fields): void
    {
        foreach ($fields as $field) {
            if (!$field instanceof UploadField || $field->isEmpty()) {
                continue;
            }

            $files = $field->isMultiple() ? $field->value() : [$field->value()];

            foreach ($files as $file) {
                $destination = $field->destination() ?? $this->defaultUploadsDestination
                    ?? throw new LogicException('No destination specified for file upload.');

                $this->uploadedFiles[] = $this->fileUploader->upload(
                    $file,
                    $destination,
                    $field->filename(),
                    $field->acceptMimeTypes(),
                    $field->overwrite(),
                );
            }
        }
    }
}
