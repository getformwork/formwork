<?php

namespace Formwork\Content;

use Formwork\Data\Attributes\Getter;
use Formwork\Data\Attributes\Setter;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Schemes\Scheme;
use Formwork\Utils\Arr;
use LogicException;

/**
 * Represents an entry of a content type defined by a scheme
 *
 * @since 3.0.0
 */
class Entry extends Model
{
    protected const string MODEL_IDENTIFIER = 'entry';

    /**
     * @param array<string, mixed> $data
     * @param string|null          $id      Name of the file without the extension, or `null` if the entry has not been saved yet
     * @param Entries              $entries Content type the entry belongs to
     */
    public function __construct(
        array $data,
        protected ?string $id,
        protected readonly Entries $entries,
    ) {
        $this->data = Arr::undot($data);
    }

    /**
     * Get the ID of the entry, or `null` if it is given when the entry is saved
     */
    #[Getter]
    public function id(): ?string
    {
        return $this->id;
    }

    #[Getter]
    public function scheme(): Scheme
    {
        return $this->entries->scheme();
    }

    /**
     * Save the entry
     *
     * @throws InvalidValueException If another entry has the same id
     * @throws LogicException        If the entry has neither an id nor a title to obtain it from
     * @throws ValidationException   If a modified value, or any value if the entry is new, is not valid
     *
     * @see Entries::save()
     */
    public function save(): void
    {
        $this->entries->save($this);
    }

    /**
     * Delete the entry
     *
     * @throws LogicException If the entry has not been saved
     *
     * @see Entries::delete()
     */
    public function delete(): void
    {
        $this->entries->delete($this);
    }

    /**
     * Set the ID, which cannot be changed once it is given
     *
     * @throws LogicException If the entry already has an ID
     */
    #[Setter]
    protected function setId(string $id): void
    {
        if ($this->id !== null) {
            throw new LogicException(sprintf('Cannot change the id of the entry "%s"', $this->id));
        }

        $this->id = $id;
    }
}
