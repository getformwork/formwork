<?php

namespace Formwork\Sanitizer\Parser;

use Dom\DocumentFragment;
use Dom\HTMLDocument;
use Dom\Node;
use RuntimeException;

/**
 * Parses markup as browsers do with the content of `<body>`
 *
 * The content of `<template>` elements is not among their child nodes, but it is serialized
 *
 * @since 3.0.0
 */
class HtmlParser implements DomParserInterface
{
    protected HTMLDocument $document;

    public function __construct()
    {
        if (!extension_loaded('dom')) {
            throw new RuntimeException(sprintf('Class %s requires the extension "dom" to be enabled', static::class));
        }

        $this->document = HTMLDocument::createEmpty();
    }

    public function parse(string $string): DocumentFragment
    {
        $body = $this->document->createElement('body');
        $body->innerHTML = $string;

        $documentFragment = $this->document->createDocumentFragment();
        $documentFragment->append(...$body->childNodes);

        return $documentFragment;
    }

    public function serialize(Node $node): string
    {
        return $this->document->saveHtml($node);
    }
}
