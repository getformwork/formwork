<?php

namespace Formwork\Panel\Actions;

use Closure;
use Formwork\Data\AbstractCollection;
use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Utils\Arr;

/**
 * @extends AbstractCollection<ActionItem>
 *
 * @since 2.5.0
 */
class ActionItemCollection extends AbstractCollection implements ArraySerializable
{
    protected bool $associative = true;

    protected ?string $dataType = ActionItem::class;

    protected bool $mutable = true;

    /**
     * Return a copy of the actions with the closures replaced by what the resolver returns for them
     *
     * @param Closure(Closure): mixed $resolver
     */
    public function resolve(Closure $resolver): self
    {
        return new self(Arr::map($this->data, fn(ActionItem $action) => $action->resolve($resolver)));
    }

    /**
     * Return the actions that can be shown, given whether the user has some permissions
     *
     * Hidden actions, actions without the needed permissions, dropdowns without actions and
     * separators with no actions on either side are removed.
     *
     * @param Closure(string): bool $hasPermission
     */
    public function available(Closure $hasPermission): self
    {
        $actions = [];
        $separator = null;

        foreach ($this->data as $id => $action) {
            if (!$action->visible() || ($action->permissions() !== null && !$hasPermission($action->permissions()))) {
                continue;
            }

            if ($action->type() === 'separator') {
                if ($actions !== []) {
                    $separator = [$id, $action];
                }
                continue;
            }

            if (($children = $action->children()) !== null) {
                $children = $children->available($hasPermission);

                if ($action->type() === 'dropdown' && $children->isEmpty()) {
                    continue;
                }

                $action = ActionItem::fromArray([...$action->toArray(), 'children' => $children]);
            }

            if ($separator !== null) {
                [$separatorId, $separatorAction] = $separator;
                $actions[$separatorId] = $separatorAction;
                $separator = null;
            }

            $actions[$id] = $action;
        }

        return new self($actions);
    }

    public function toArray(): array
    {
        return Arr::map($this->data, fn(ActionItem $action) => $action->toArray());
    }

    public static function fromArray(array $data): self
    {
        return new self(Arr::map($data, fn(array $action, string $id) => ActionItem::fromArray([...$action, 'id' => $id])));
    }
}
