<?php

namespace Formwork\Fields\Types;

use Formwork\Config\Config;
use Formwork\Fields\FieldCollection;
use Formwork\Parsers\Markdown;
use Formwork\Site;
use Formwork\Utils\Str;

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
        return $this->toHTML();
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

    /**
     * Convert the field value to HTML
     */
    public function toHTML(): string
    {
        return Markdown::parse(
            (string) $this->value(),
            [
                'site'                 => $this->site,
                'baseRoute'            => $this->site->currentPage()?->route() ?? '/',
                'allowHtml'            => $this->config->getBool('system.pages.content.allowHtml'),
                'addHeadingIds'        => $this->config->getBool('system.pages.content.addHeadingIds'),
                'useCachedImages'      => $this->config->getBool('system.pages.content.useCachedImages'),
                'commonmarkExtensions' => $this->config->getArray('system.pages.content.commonmarkExtensions', []),
            ],
        );
    }

    /**
     * Get the field value as plain text
     *
     * Since HTML entities are decoded, the result can contain characters like `<` and `&`
     * and must be escaped when printed in HTML
     */
    public function toPlainText(): string
    {
        return Str::removeHTML($this->toHTML());
    }

    public function return(): static
    {
        return $this;
    }
}
