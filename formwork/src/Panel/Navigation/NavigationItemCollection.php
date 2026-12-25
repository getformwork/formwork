<?php

namespace Formwork\Panel\Navigation;

use Closure;
use Formwork\Collections\AbstractCollection;
use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Utils\Arr;

/**
 * @extends AbstractCollection<NavigationItem>
 */
class NavigationItemCollection extends AbstractCollection implements ArraySerializable
{
    protected bool $associative = true;

    protected ?string $dataType = NavigationItem::class;

    protected bool $mutable = true;

    /**
     * Return a copy of the items with the closures replaced by what the resolver returns for them
     *
     * @param Closure(Closure): mixed $resolver
     *
     * @since 2.5.0
     */
    public function resolve(Closure $resolver): self
    {
        return new self(Arr::map($this->data, fn(NavigationItem $item) => $item->resolve($resolver)));
    }

    /**
     * Return the items that can be shown, given whether the user has some permissions
     *
     * Hidden items and items without the needed permissions are removed, also among the children.
     *
     * @param Closure(string): bool $hasPermission
     *
     * @since 2.5.0
     */
    public function available(Closure $hasPermission): self
    {
        $items = [];

        foreach ($this->data as $id => $item) {
            if (!$item->visible() || ($item->permissions() !== null && !$hasPermission($item->permissions()))) {
                continue;
            }

            if (($children = $item->children()) !== null) {
                $item = new NavigationItem($item->id(), [...$item->toArray(), 'children' => $children->available($hasPermission)]);
            }

            $items[$id] = $item;
        }

        return new self($items);
    }

    public function toArray(): array
    {
        return Arr::map($this->data, fn(NavigationItem $navigationItem) => $navigationItem->toArray());
    }

    public static function fromArray(array $data): self
    {
        return new self(Arr::map($data, fn(array $item, string $id) => NavigationItem::fromArray([...$item, 'id' => $id])));
    }
}
