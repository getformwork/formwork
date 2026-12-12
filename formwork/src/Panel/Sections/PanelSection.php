<?php

namespace Formwork\Panel\Sections;

use Closure;
use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Utils\Html;

/**
 * Section of a panel view, whose content is rendered by a view
 *
 * Any property can be a closure, called with the context of the sections when they are shown.
 *
 * @since 2.5.0
 */
class PanelSection implements ArraySerializable
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        protected string $id,
        protected array $data,
    ) {}

    /**
     * Get the id of the section
     */
    public function id(): string
    {
        return $this->id;
    }

    /**
     * Get the view rendering the content of the section
     */
    public function view(): string
    {
        return $this->data['view'];
    }

    /**
     * Get the variables passed to the view, in addition to those of the panel view
     *
     * @return array<string, mixed>
     */
    public function vars(): array
    {
        return $this->data['vars'] ?? [];
    }

    /**
     * Get the title shown in the header of the section, if any
     */
    public function title(): ?string
    {
        return $this->data['title'] ?? null;
    }

    /**
     * Get the width of the section, as a fraction of the row like `1-3`
     */
    public function width(): string
    {
        return $this->data['width'] ?? '1-1';
    }

    /**
     * Return whether the section can be collapsed by clicking its header
     */
    public function collapsible(): bool
    {
        return $this->data['collapsible'] ?? false;
    }

    /**
     * Return whether the section is collapsed until the user expands it
     */
    public function collapsed(): bool
    {
        return $this->data['collapsed'] ?? false;
    }

    /**
     * Return whether the view is rendered as it is, without the section around it, like for views rendering their own sections
     */
    public function wrap(): bool
    {
        return $this->data['wrap'] ?? true;
    }

    /**
     * Get the permissions needed to see the section, in addition to those of the panel view
     */
    public function permissions(): ?string
    {
        return $this->data['permissions'] ?? null;
    }

    /**
     * Return whether the section is visible
     */
    public function visible(): bool
    {
        return $this->data['visible'] ?? true;
    }

    /**
     * Get the classes of the section, given as a string or as a list like those of `Html::classes()`
     */
    public function class(): ?string
    {
        $classes = $this->data['class'] ?? null;

        return is_array($classes) ? Html::classes($classes) : $classes;
    }

    /**
     * Get other HTML attributes of the section, overriding the default ones like `id`
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return $this->data['attributes'] ?? [];
    }

    /**
     * Return a copy of the section with the closures replaced by what the resolver returns for them
     *
     * @param Closure(Closure): mixed $resolver
     * @param list<string>            $except   Properties whose closures are left to resolve later
     */
    public function resolve(Closure $resolver, array $except = []): self
    {
        $data = [];

        foreach ($this->data as $key => $value) {
            $data[$key] = $value instanceof Closure && !in_array($key, $except, true) ? $resolver($value) : $value;
        }

        return new self($this->id, $data);
    }

    public function toArray(): array
    {
        return [...$this->data, 'id' => $this->id];
    }

    public static function fromArray(array $data): self
    {
        return new self($data['id'], $data);
    }
}
