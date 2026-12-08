<?php

namespace Formwork\Panel\Actions;

use Closure;
use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Utils\Html;

/**
 * Action of the panel, shown as a button, a link, a dropdown, a button group or a separator
 *
 * Any property can be a closure, called with the context of the actions when they are shown.
 *
 * @since 2.5.0
 */
class ActionItem implements ArraySerializable
{
    /**
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(protected string $id, array $data)
    {
        foreach ($data as $key => $value) {
            if ($key === 'children' && is_array($value)) {
                $value = ActionItemCollection::fromArray($value);
            }
            $this->data[$key] = $value;
        }
    }

    /**
     * Get the action id
     */
    public function id(): string
    {
        return $this->id;
    }

    /**
     * Get the action type: `button`, `link`, `dropdown`, `group` or `separator`
     *
     * Actions with a URI, even if `null` like links that are disabled, are links, the others are buttons by default.
     */
    public function type(): string
    {
        return $this->data['type'] ?? (array_key_exists('uri', $this->data) ? 'link' : 'button');
    }

    /**
     * Get the action label
     */
    public function label(): ?string
    {
        return $this->data['label'] ?? null;
    }

    /**
     * Get the action icon
     */
    public function icon(): ?string
    {
        return $this->data['icon'] ?? null;
    }

    /**
     * Return whether only the icon is shown, with the label as title
     */
    public function iconOnly(): bool
    {
        return $this->data['iconOnly'] ?? false;
    }

    /**
     * Get the button variant: `link`, `accent`, `secondary` or `danger`
     */
    public function variant(): string
    {
        return $this->data['variant'] ?? 'link';
    }

    /**
     * Get the permissions needed to see the action
     */
    public function permissions(): ?string
    {
        return $this->data['permissions'] ?? null;
    }

    /**
     * Return whether the action is visible
     */
    public function visible(): bool
    {
        return $this->data['visible'] ?? true;
    }

    /**
     * Return whether the action is disabled
     */
    public function disabled(): bool
    {
        return $this->data['disabled'] ?? false;
    }

    /**
     * Get the modal opened by the action
     */
    public function modal(): ?string
    {
        return $this->data['modal'] ?? null;
    }

    /**
     * Get the URI the modal opened by the action submits to
     */
    public function modalAction(): ?string
    {
        return $this->data['modalAction'] ?? null;
    }

    /**
     * Get the command of the panel scripts run by the action
     */
    public function command(): ?string
    {
        return $this->data['command'] ?? null;
    }

    /**
     * Get the URI of a link
     */
    public function uri(): ?string
    {
        return $this->data['uri'] ?? null;
    }

    /**
     * Get the target of a link, or of the form submitted by the action
     */
    public function target(): ?string
    {
        return $this->data['target'] ?? null;
    }

    /**
     * Return whether the action submits the form it is in
     */
    public function submit(): bool
    {
        return $this->data['submit'] ?? false;
    }

    /**
     * Get the URI the form is submitted to, instead of the form action
     */
    public function formAction(): ?string
    {
        return $this->data['formAction'] ?? null;
    }

    /**
     * Get the badge shown after the label
     */
    public function badge(): ?string
    {
        return $this->data['badge'] ?? null;
    }

    /**
     * Get the additional classes of the action
     *
     * Classes can be given as a string or as a list like the one of `Html::classes()`.
     */
    public function class(): ?string
    {
        return $this->classes('class');
    }

    /**
     * Get the classes of the label, e.g. to show it only on larger screens
     *
     * Classes can be given as a string or as a list like the one of `Html::classes()`.
     */
    public function labelClass(): ?string
    {
        return $this->classes('labelClass');
    }

    /**
     * Get the additional `data-*` attributes of the action
     *
     * @return array<string, scalar|null>
     */
    public function data(): array
    {
        return $this->data['data'] ?? [];
    }

    /**
     * Get the actions of a dropdown or a button group
     */
    public function children(): ?ActionItemCollection
    {
        return $this->data['children'] ?? null;
    }

    /**
     * Return a copy of the action with the closures replaced by what the resolver returns for them
     *
     * @param Closure(Closure): mixed $resolver
     */
    public function resolve(Closure $resolver): self
    {
        $data = [];

        foreach ($this->data as $key => $value) {
            if ($value instanceof Closure) {
                $value = $resolver($value);
            }
            if ($key === 'children') {
                $value = ($value instanceof ActionItemCollection ? $value : ActionItemCollection::fromArray($value ?? []))->resolve($resolver);
            }
            $data[$key] = $value;
        }

        return new self($this->id, $data);
    }

    public function toArray(): array
    {
        $data = $this->data;
        if (isset($data['children']) && $data['children'] instanceof ActionItemCollection) {
            $data['children'] = $data['children']->toArray();
        }
        return [...$data, 'id' => $this->id];
    }

    public static function fromArray(array $data): self
    {
        return new self($data['id'], $data);
    }

    /**
     * Get the classes of the given property, as a string
     */
    protected function classes(string $key): ?string
    {
        $classes = $this->data[$key] ?? null;

        return is_array($classes) ? Html::classes($classes) : $classes;
    }
}
