<?php

namespace Formwork\Fields\Types;

use Formwork\Config\Config;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\Values\MarkdownValue;
use Formwork\Site;

/**
 * @since 3.0.0
 */
class MarkdownField extends TextareaField
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        protected Config $config,
        protected Site $site,
    ) {
        parent::__construct($name, $data, $parentFieldCollection);
    }

    public function __toString(): string
    {
        return (string) $this->toValue();
    }

    /**
     * Return the rows displayed by default in the textarea
     *
     * If not set, the default is 15 rows
     */
    public function rows(): int
    {
        return $this->get('rows', 15);
    }

    public function toValue(): MarkdownValue
    {
        return new MarkdownValue($this->stringValue(), $this->config, $this->site);
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof MarkdownValue ? $value->toMarkdown() : $value;
    }
}
