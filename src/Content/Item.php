<?php

namespace Formwork\Content;

use Formwork\Data\Attributes\Getter;
use Formwork\Files\FileCollection;
use Formwork\Schemes\Scheme;
use Formwork\Utils\Arr;

/**
 * Represents an item of a content type defined by a scheme
 *
 * @since 3.0.0
 */
class Item extends Model
{
    protected const string MODEL_IDENTIFIER = 'item';

    /**
     * @param array<string, mixed> $data
     * @param string|null          $id    Name of the file without the extension, or `null` if the item has not been saved yet
     * @param Items                $items Content type the item belongs to
     */
    public function __construct(
        array $data,
        protected ?string $id,
        protected Items $items,
    ) {
        $this->data = Arr::undot($data);
    }

    /**
     * Get the id of the item, or `null` if it is given when the item is saved
     */
    #[Getter]
    public function id(): ?string
    {
        return $this->id;
    }

    #[Getter]
    public function scheme(): Scheme
    {
        return $this->items->scheme();
    }

    /**
     * Get the route of the item, or `null` if the items do not have their own pages or it has not been saved yet
     */
    #[Getter]
    public function route(): ?string
    {
        return $this->id !== null ? $this->items->routeOf($this->id) : null;
    }

    /**
     * Get the URI of the item, or `null` if it has no route
     */
    public function uri(bool|string $includeLanguage = true): ?string
    {
        $route = $this->route();

        return $route !== null ? $this->app()->site()->uri($route, $includeLanguage) : null;
    }

    /**
     * Return whether the item is the one being displayed
     */
    public function isCurrent(): bool
    {
        return $this->app()->currentPage() === $this;
    }

    /**
     * Render the item with the template of its content type
     */
    public function render(): string
    {
        return $this->items->template()->render(['item' => $this]);
    }

    /**
     * Get the files which can be used by the item, which are the ones shared by the whole site
     */
    public function files(): FileCollection
    {
        return $this->app()->site()->files();
    }

    /**
     * Save the item
     *
     * @see Items::save()
     */
    public function save(): void
    {
        $this->items->save($this);
    }

    /**
     * Delete the item
     *
     * @see Items::delete()
     */
    public function delete(): void
    {
        $this->items->delete($this);
    }

    /**
     * @internal
     *
     * @param string|null $id Id the item has been saved with
     */
    public function markAsSaved(?string $id = null): void
    {
        parent::markAsSaved();

        $this->id = $id ?? $this->id;
    }
}
