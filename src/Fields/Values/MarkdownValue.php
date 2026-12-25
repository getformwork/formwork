<?php

namespace Formwork\Fields\Values;

use Formwork\Config\Config;
use Formwork\Parsers\Markdown;
use Formwork\Site;
use Formwork\Utils\Str;
use Stringable;

/**
 * Value of a markdown field
 *
 * @since 3.0.0
 */
final readonly class MarkdownValue implements Stringable
{
    public function __construct(
        private string $markdown,
        private Config $config,
        private Site $site,
    ) {}

    /**
     * Return the text as HTML
     */
    public function __toString(): string
    {
        return $this->toHTML();
    }

    /**
     * Return whether there is no text
     */
    public function isEmpty(): bool
    {
        return $this->markdown === '';
    }

    /**
     * Return the text as it is written, before being converted
     */
    public function toMarkdown(): string
    {
        return $this->markdown;
    }

    /**
     * Return the text as HTML
     */
    public function toHTML(): string
    {
        return Markdown::parse(
            $this->markdown,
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
     * Return the text without formatting
     *
     * Since HTML entities are decoded, the result can contain characters like `<` and `&`
     * and must be escaped when printed in HTML
     */
    public function toPlainText(): string
    {
        return Str::removeHTML($this->toHTML());
    }
}
