<?php

namespace Formwork\Fields\Values;

use Formwork\App;
use Formwork\Pages\Page;
use Formwork\Parsers\Markdown;
use Formwork\Utils\Str;
use Stringable;

/**
 * Represents the value of a Markdown field and converts it to HTML
 *
 * @since 3.0.0
 */
final readonly class MarkdownValue implements Stringable
{
    /**
     * @param Page|null $page Page which contains the text, used to resolve its links and images. By default it is the current one
     */
    public function __construct(
        private string $markdown,
        private App $app,
        private ?Page $page = null,
    ) {}

    /**
     * Return the text as HTML
     */
    public function __toString(): string
    {
        return $this->toHtml();
    }

    /**
     * Check if there is no text
     */
    public function isEmpty(): bool
    {
        return $this->markdown === '';
    }

    /**
     * Get the text as it is written, before being converted
     */
    public function toMarkdown(): string
    {
        return $this->markdown;
    }

    /**
     * Return the text as HTML
     */
    public function toHtml(): string
    {
        $config = $this->app->config();
        $page = $this->page ?? $this->app->site()->currentPage() ?? $this->app->site()->content('pages')->find('/');

        return Markdown::parse(
            $this->markdown,
            [
                'site'                 => $this->app->site(),
                'files'                => $page?->files(),
                'baseRoute'            => $page?->route() ?? '/',
                'allowHtml'            => $config->getBool('system.pages.content.allowHtml'),
                'addHeadingIds'        => $config->getBool('system.pages.content.addHeadingIds'),
                'useCachedImages'      => $config->getBool('system.pages.content.useCachedImages'),
                'commonmarkExtensions' => $config->getArray('system.pages.content.commonmarkExtensions', []),
            ],
        );
    }

    /**
     * Get the text without formatting
     *
     * Since HTML entities are decoded, the result can contain characters like `<` and `&`
     * and must be escaped when printed in HTML
     */
    public function toPlainText(): string
    {
        return Str::removeHtml($this->toHtml());
    }
}
