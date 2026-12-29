<?php

namespace Formwork\Sanitizer\Parser;

use Dom\DocumentFragment;
use Dom\Node;
use Dom\XMLDocument;
use DOMException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Parses XML markup into a document fragment
 *
 * @since 3.0.0
 */
class XmlParser implements DomParserInterface
{
    /**
     * @throws RuntimeException If the `dom` extension is not loaded
     */
    public function __construct()
    {
        if (!extension_loaded('dom')) {
            throw new RuntimeException(sprintf('Class %s requires the extension "dom" to be enabled', static::class));
        }
    }

    public function parse(string $string): ?DocumentFragment
    {
        try {
            // Unlike with `DocumentFragment::appendXml()`, namespace declarations are kept where they are
            $document = @XMLDocument::createFromString('<fragment>' . $this->removeProlog($string) . '</fragment>', LIBXML_NONET);
        } catch (DOMException) {
            return null;
        }

        $documentFragment = $document->createDocumentFragment();
        $documentFragment->append(...$document->documentElement->childNodes ?? []);

        return $documentFragment;
    }

    public function serialize(Node $node): string
    {
        $document = $node->ownerDocument;

        if (!($document instanceof XMLDocument) || ($xml = $document->saveXml($node)) === false) {
            throw new UnexpectedValueException('Cannot serialize the node as XML');
        }

        return $xml;
    }

    /**
     * Remove the document prolog (byte order mark, XML declaration, processing instructions,
     * document type declaration and comments before the root element)
     *
     * Document fragments cannot contain a prolog, so it would make the whole markup invalid.
     * The document type declaration is discarded with any entity it defines.
     */
    protected function removeProlog(string $string): string
    {
        return preg_replace('/^(?:\xEF\xBB\xBF|\s+|<\?.*?\?>|<!DOCTYPE\b[^\[>]*(?:\[.*?\])?\s*>|<!--.*?-->)+/s', '', $string) ?? $string;
    }
}
