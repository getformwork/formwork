<?php

namespace Formwork\Panel\Sections;

use Closure;
use Formwork\Data\AbstractCollection;
use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Utils\Arr;

/**
 * @extends AbstractCollection<PanelSection>
 *
 * @since 2.5.0
 */
class PanelSectionCollection extends AbstractCollection implements ArraySerializable
{
    protected bool $associative = true;

    protected ?string $dataType = PanelSection::class;

    protected bool $mutable = true;

    /**
     * Return a copy of the sections with the closures replaced by what the resolver returns for them
     *
     * @param Closure(Closure): mixed $resolver
     * @param list<string>            $except   Properties whose closures are left to resolve later
     */
    public function resolve(Closure $resolver, array $except = []): self
    {
        return new self(Arr::map($this->data, fn(PanelSection $section) => $section->resolve($resolver, $except)));
    }

    /**
     * Return the sections that can be shown, given whether the user has some permissions
     *
     * @param Closure(string): bool $hasPermission
     */
    public function available(Closure $hasPermission): self
    {
        return $this->filter(fn(PanelSection $section) => $section->visible() && ($section->permissions() === null || $hasPermission($section->permissions())));
    }

    public function toArray(): array
    {
        return Arr::map($this->data, fn(PanelSection $section) => $section->toArray());
    }

    public static function fromArray(array $data): self
    {
        return new self(Arr::map($data, fn(array $section, string $id) => PanelSection::fromArray([...$section, 'id' => $id])));
    }
}
