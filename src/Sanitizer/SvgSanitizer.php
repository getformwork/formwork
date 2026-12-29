<?php

namespace Formwork\Sanitizer;

use Dom\Attr;
use Dom\Comment;
use Dom\DocumentFragment;
use Dom\Element;
use Dom\Node;
use Dom\NodeList;
use Dom\ProcessingInstruction;
use Formwork\Sanitizer\Parser\DomParserInterface;
use Formwork\Sanitizer\Parser\XmlParser;
use Formwork\Sanitizer\Reference\SvgReference;
use UnexpectedValueException;

/**
 * Removes unsafe elements and attributes from SVG images
 */
class SvgSanitizer extends DomSanitizer
{
    protected array $allowedElements = SvgReference::ALLOWED_ELEMENTS;

    protected array $allowedAttributes = SvgReference::ALLOWED_ATTRIBUTES;

    protected array $uriAttributes = SvgReference::URI_ATTRIBUTES;

    /**
     * @var list<string>
     */
    protected array $smilElements = SvgReference::SMIL_ELEMENTS;

    public function __construct(
        protected readonly DomParserInterface $domParser = new XmlParser(),
    ) {}

    protected function isValidDocument(DocumentFragment $documentFragment): bool
    {
        $svg = $documentFragment->firstElementChild;

        return $svg !== null
            && $documentFragment->childElementCount === 1
            && $this->getElementName($svg) === 'svg'
            && in_array($svg->namespaceURI, [null, SvgReference::NAMESPACE_URI], true);
    }

    protected function sanitizeDocumentFragment(DocumentFragment $documentFragment): void
    {
        parent::sanitizeDocumentFragment($documentFragment);
        $this->addExplicitSvgNamespace($documentFragment);
    }

    /**
     * @param NodeList<Node> $nodeList
     */
    protected function sanitizeNodes(NodeList $nodeList): void
    {
        foreach (iterator_to_array($nodeList) as $node) {
            if ($node instanceof ProcessingInstruction || ($node instanceof Comment && !$this->isSafeComment($node->data))) {
                $node->remove();
            }
        }

        parent::sanitizeNodes($nodeList);
    }

    protected function sanitizeNode(Element $element): void
    {
        if ($this->getElementName($element) === 'style' && !$this->isSafeStyle($element)) {
            $element->remove();
            return;
        }

        parent::sanitizeNode($element);
    }

    protected function isSafeAttribute(Element $element, Attr $attribute): bool
    {
        if (!parent::isSafeAttribute($element, $attribute)) {
            return false;
        }

        return $attribute->name !== 'attributeName'
            || !in_array($this->getElementName($element), $this->smilElements, true)
            || $this->isSafeSmilAttributeName($attribute->value);
    }

    /**
     * Put the SVG document in its namespace, with the elements which are in none
     *
     * @throws UnexpectedValueException If the document has no root element
     */
    protected function addExplicitSvgNamespace(DocumentFragment $documentFragment): void
    {
        $svg = $documentFragment->firstElementChild ?? throw new UnexpectedValueException('Invalid SVG document');

        if ($svg->namespaceURI !== null) {
            return;
        }

        foreach ([$svg, ...$svg->getElementsByTagName('*')] as $element) {
            if ($element->namespaceURI === null) {
                $element->removeAttribute('xmlns');
                $element->rename(SvgReference::NAMESPACE_URI, $element->localName);
            }
        }
    }

    /**
     * Check if a `<style>` element cannot hide markup from the HTML parser of browsers
     */
    private function isSafeStyle(Element $element): bool
    {
        // Standalone SVG serialized as XML has its text escaped, so markup cannot be injected
        if (!$this->embedded && $this->domParser instanceof XmlParser) {
            return true;
        }

        // The text of HTML `<style>` elements, which can be inside e.g. `<title>`, is not escaped
        return preg_match('/<[a-z\/!?]/i', $element->textContent ?? '') === 0;
    }

    /**
     * Check if a comment is read by browsers as it is by XML parsers
     */
    private function isSafeComment(string $data): bool
    {
        // Browsers end comments in foreign content early at `<!-->`, `<!--->` and `--!>`, so the markup that follows
        // would be parsed
        return !str_starts_with($data, '>')
            && !str_starts_with($data, '->')
            && !str_contains($data, '--')
            && !str_ends_with($data, '-');
    }

    /**
     * Check if the SMIL `attributeName` is allowed and not a URI attribute (which would be unsafe)
     */
    private function isSafeSmilAttributeName(string $attributeName): bool
    {
        return in_array($attributeName, $this->allowedAttributes, true)
            && !in_array($attributeName, $this->uriAttributes, true);
    }
}
