<?php

namespace Formwork\Sanitizer;

use Dom\Attr;
use Dom\CDATASection;
use Dom\DocumentFragment;
use Dom\Element;
use Dom\Node;
use Dom\NodeList;
use Formwork\Sanitizer\Parser\DomParserInterface;
use Formwork\Sanitizer\Parser\HtmlParser;
use Formwork\Utils\Uri;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Base class of all sanitizers, which remove unsafe elements and attributes from markup
 */
class DomSanitizer
{
    /**
     * Allowed elements
     *
     * @var list<string>
     */
    protected array $allowedElements = [];

    /**
     * Allowed attributes
     *
     * @var list<string>
     */
    protected array $allowedAttributes = [];

    /**
     * URI attributes
     *
     * @var list<string>
     */
    protected array $uriAttributes = [];

    /**
     * Allowed URI schemes
     *
     * @var list<string>
     */
    protected array $allowedUriSchemes = ['http', 'https'];

    /**
     * Element sanitizers
     *
     * @var array<string, class-string<DomSanitizer>>
     */
    protected array $elementSanitizers = [];

    /**
     * Method used to sanitize elements
     */
    protected SanitizeElementsMethod $sanitizeElementsMethod = SanitizeElementsMethod::Remove;

    /**
     * Whether to allow external URIs
     */
    protected bool $allowExternalUris = true;

    /**
     * Whether the markup is embedded in a document sanitized by another sanitizer
     */
    protected bool $embedded = false;

    /**
     * @throws RuntimeException If the `dom` extension is not loaded
     */
    public function __construct(
        protected readonly DomParserInterface $domParser = new HtmlParser(),
    ) {
        if (!extension_loaded('dom')) {
            throw new RuntimeException(sprintf('Class %s requires the extension "dom" to be enabled', static::class));
        }
    }

    /**
     * Set the method used to sanitize elements
     */
    public function sanitizeElementsMethod(SanitizeElementsMethod $sanitizeElementsMethod): static
    {
        $this->sanitizeElementsMethod = $sanitizeElementsMethod;
        return $this;
    }

    /**
     * Disallow external URIs
     */
    public function disallowExternalUris(): static
    {
        $this->allowExternalUris = false;
        return $this;
    }

    /**
     * Set the allowed elements
     *
     * @param list<string> $elements
     */
    public function allowedElements(array $elements): static
    {
        $this->allowedElements = $elements;
        return $this;
    }

    /**
     * Set the allowed attributes
     *
     * @param list<string> $attributes
     */
    public function allowedAttributes(array $attributes): static
    {
        $this->allowedAttributes = $attributes;
        return $this;
    }

    /**
     * Set the allowed URI schemes
     *
     * @param list<string> $schemes
     */
    public function allowedUriSchemes(array $schemes): static
    {
        $this->allowedUriSchemes = $schemes;
        return $this;
    }

    /**
     * Sanitize a string containing markup
     *
     * @throws UnexpectedValueException If the markup cannot be parsed into a valid document
     */
    public function sanitize(string $data): string
    {
        if (!$this->isValidData($data)) {
            throw new InvalidArgumentException('Invalid data to sanitize');
        }

        $documentFragment = $this->domParser->parse($data);

        if ($documentFragment === null || !$this->isValidDocument($documentFragment)) {
            throw new UnexpectedValueException('Invalid parsed DOM document');
        }

        $this->sanitizeDocumentFragment($documentFragment);

        return $this->domParser->serialize($documentFragment);
    }

    /**
     * Check if the data is valid Unicode
     */
    protected function isValidData(string $data): bool
    {
        return $data === '' || preg_match('//u', $data);
    }

    /**
     * Check if a document fragment is valid
     */
    protected function isValidDocument(DocumentFragment $documentFragment): bool
    {
        return true;
    }

    /**
     * Sanitize a document fragment
     */
    protected function sanitizeDocumentFragment(DocumentFragment $documentFragment): void
    {
        $this->sanitizeNodes($documentFragment->childNodes);
    }

    /**
     * Sanitize a list of nodes
     *
     * @param NodeList<Node> $nodeList
     */
    protected function sanitizeNodes(NodeList $nodeList): void
    {
        // The list is live, so it changes while nodes are removed
        foreach (iterator_to_array($nodeList) as $node) {
            // Browsers read CDATA sections as comments outside foreign content, so convert them to text
            if ($node instanceof CDATASection) {
                $node->replaceWith($node->data);
                continue;
            }

            if ($node instanceof Element) {
                $this->sanitizeNode($node);
            }
        }
    }

    /**
     * Sanitize an element
     */
    protected function sanitizeNode(Element $element): void
    {
        $name = $this->getElementName($element);

        // The content of templates is not among their child nodes, so it cannot be sanitized
        if ($name === 'template' || !in_array($name, $this->allowedElements, true)) {
            if ($this->sanitizeElementsMethod === SanitizeElementsMethod::Escape) {
                $element->replaceWith($this->domParser->serialize($element));
            } else {
                $element->remove();
            }
            return;
        }

        if (isset($this->elementSanitizers[$name])) {
            $sanitizer = new $this->elementSanitizers[$name]();
            $sanitizer->allowExternalUris = $this->allowExternalUris;
            $sanitizer->embedded = true;
            $sanitizer->sanitizeNode($element);
            return;
        }

        $this->sanitizeNodeAttributes($element);

        $this->sanitizeNodes($element->childNodes);
    }

    /**
     * Get the name of an element with its prefix, as it is written in the markup
     */
    protected function getElementName(Element $element): string
    {
        return $element->prefix === null ? $element->localName : $element->nodeName;
    }

    /**
     * Sanitize the attributes of an element
     */
    protected function sanitizeNodeAttributes(Element $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            if (!$this->isSafeAttribute($element, $attribute)) {
                $element->removeAttributeNode($attribute);
            }
        }
    }

    /**
     * Check if an attribute is allowed and its value is safe
     */
    protected function isSafeAttribute(Element $element, Attr $attribute): bool
    {
        return in_array($attribute->name, $this->allowedAttributes, true)
            && (!in_array($attribute->name, $this->uriAttributes, true) || $this->isSafeUriAttribute($element, $attribute));
    }

    /**
     * Decode a URI by removing invalid characters and decoding HTML entities
     *
     * @throws RuntimeException If the URI cannot be decoded
     */
    protected function decodeUri(string $uri): string
    {
        $uri = rawurldecode($uri);

        $uri = preg_replace('/&(?:#\d+|#[xX][a-fA-F0-9]+|AElig|AMP|Aacute|Acirc|Agrave|Aring|Atilde|Auml|COPY|Ccedil|ETH|Eacute|Ecirc|Egrave|Euml|GT|Iacute|Icirc|Igrave|Iuml|LT|Ntilde|Oacute|Ocirc|Ograve|Oslash|Otilde|Ouml|QUOT|REG|THORN|Uacute|Ucirc|Ugrave|Uuml|Yacute|aacute|acirc|acute|aelig|agrave|amp|aring|atilde|auml|brvbar|ccedil|cedil|cent|copy|curren|deg|divide|eacute|ecirc|egrave|eth|euml|frac12|frac14|frac34|gt|iacute|icirc|iexcl|igrave|iquest|iuml|laquo|lt|macr|micro|middot|nbsp|not|ntilde|oacute|ocirc|ograve|ordf|ordm|oslash|otilde|ouml|para|plusmn|pound|quot|raquo|reg|sect|shy|sup1|sup2|sup3|szlig|thorn|times|uacute|ucirc|ugrave|uml|uuml|yacute|yen|yuml)(?!;)/', '$0;', $uri)
            ?? throw new RuntimeException('Cannot replace malformed HTML entities');

        $uri = html_entity_decode($uri);

        if (($uri = filter_var($uri, FILTER_SANITIZE_URL)) === false) {
            throw new RuntimeException('Cannot sanitize URI');
        }

        return $uri;
    }

    /**
     * Check if the given URI attribute is safe according to the allowed URI schemes and external URI policy
     */
    protected function isSafeUriAttribute(Element $element, Attr $attribute): bool
    {
        return $this->isSafeUri($attribute->value);
    }

    /**
     * Check if the given URI is safe according to the allowed URI schemes and external URI policy
     */
    protected function isSafeUri(string $uri): bool
    {
        $uri = $this->decodeUri($uri);

        $scheme = Uri::scheme($uri);

        if ($scheme === null && !str_starts_with($uri, '//')) {
            return true;
        }

        return $this->allowExternalUris && in_array($scheme, $this->allowedUriSchemes, true);
    }
}
