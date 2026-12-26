<?php

namespace Formwork\Sanitizer;

use Dom\Attr;
use Dom\Element;
use Formwork\Sanitizer\Reference\HtmlReference;

/**
 * Removes unsafe elements and attributes from HTML
 */
class HtmlSanitizer extends DomSanitizer
{
    protected array $allowedElements = HtmlReference::ALLOWED_ELEMENTS;

    protected array $allowedAttributes = HtmlReference::ALLOWED_ATTRIBUTES;

    protected array $uriAttributes = HtmlReference::URI_ATTRIBUTES;

    /**
     * @var list<string>
     */
    protected array $allowedUriSchemes = ['http', 'https', 'mailto'];

    /**
     * @var array<string, class-string<DomSanitizer>>
     */
    protected array $elementSanitizers = [
        'svg' => SvgSanitizer::class,
    ];

    protected function isSafeAttribute(Element $element, Attr $attribute): bool
    {
        if (!parent::isSafeAttribute($element, $attribute)) {
            return false;
        }

        return $attribute->name !== 'content'
            || $this->getElementName($element) !== 'meta'
            || strcasecmp($element->getAttribute('http-equiv') ?? '', 'refresh') !== 0
            || $this->isSafeMetaRefresh($attribute->value);
    }

    protected function isSafeUriAttribute(Element $element, Attr $attribute): bool
    {
        if (!in_array($attribute->name, ['srcset', 'imagesrcset'], true)) {
            return parent::isSafeUriAttribute($element, $attribute);
        }

        $sources = explode(',', $attribute->value);

        return array_all($sources, fn($source) => !preg_match('/^\s*+(\S++)(\s*+\d+[wx])?+/', $source, $matches) || $this->isSafeUri($matches[1]));
    }

    /**
     * Return whether the given `<meta http-equiv="refresh" content="...">` is safe
     */
    private function isSafeMetaRefresh(string $content): bool
    {
        if (!preg_match('/^(?:\s*+([\d.]++)\s*+[,;]?+(?:\s*+url\s*+=)?+)(.+)(?:\s*)$/is', $content, $matches)) {
            return true;
        }

        return $this->isSafeUri(trim($matches[2], " \t\n\r\f\"'"));
    }
}
