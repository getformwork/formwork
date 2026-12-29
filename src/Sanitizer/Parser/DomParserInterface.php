<?php

namespace Formwork\Sanitizer\Parser;

use Dom\DocumentFragment;
use Dom\Node;
use UnexpectedValueException;

/**
 * Interface for the parsers used by sanitizers
 */
interface DomParserInterface
{
    /**
     * Parse a string into a document fragment, or return `null` if it is not valid
     */
    public function parse(string $string): ?DocumentFragment;

    /**
     * Serialize a node returned by the parser into a string
     *
     * @throws UnexpectedValueException If the node cannot be serialized
     */
    public function serialize(Node $node): string;
}
