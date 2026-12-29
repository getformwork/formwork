<?php

namespace Formwork\Fields\Types;

use Formwork\App;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\Values\MarkdownValue;
use Formwork\Pages\Page;

/**
 * Handles a text written in Markdown
 *
 * @since 3.0.0
 */
class MarkdownField extends TextareaField
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentCollection,
        protected readonly App $app,
    ) {
        parent::__construct($name, $data, $parentCollection);
    }

    public function __toString(): string
    {
        return (string) $this->toValue();
    }

    /**
     * Get the rows displayed by default in the textarea
     *
     * If not set, the default is 15 rows
     */
    public function rows(): int
    {
        return $this->get('rows', 15);
    }

    public function toValue(): MarkdownValue
    {
        $model = $this->parentCollection()?->model();

        return new MarkdownValue($this->stringValue(), $this->app, $model instanceof Page ? $model : null);
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof MarkdownValue ? $value->toMarkdown() : $value;
    }
}
