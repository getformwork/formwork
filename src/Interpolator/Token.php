<?php

namespace Formwork\Interpolator;

use Stringable;

/**
 * Represents a token of an expression, with its type, value and position
 */
class Token implements Stringable
{
    /**
     * Identifier token type
     */
    public const string TYPE_IDENTIFIER = 'identifier';

    /**
     * Number token type
     */
    public const string TYPE_NUMBER = 'number';

    /**
     * String token type
     */
    public const string TYPE_STRING = 'string';

    /**
     * Punctuation token type
     */
    public const string TYPE_PUNCTUATION = 'punctuation';

    /**
     * Arrow token type
     */
    public const string TYPE_ARROW = 'arrow';

    /**
     * End token type
     */
    public const string TYPE_END = 'end';

    public function __construct(
        protected readonly string $type,
        protected readonly ?string $value,
        protected readonly int $position,
    ) {}

    public function __toString(): string
    {
        return sprintf(
            'token%s of type %s',
            $this->value === null ? '' : ' "' . $this->value . '"',
            $this->type,
        );
    }

    /**
     * Get the token type
     */
    public function type(): string
    {
        return $this->type;
    }

    /**
     * Get the token value
     */
    public function value(): ?string
    {
        return $this->value;
    }

    /**
     * Get the token position
     */
    public function position(): int
    {
        return $this->position;
    }

    /**
     * Check if the token matches the given type and value
     */
    public function test(string $type, ?string $value = null): bool
    {
        if (func_num_args() < 2) {
            return $this->type === $type;
        }
        return $this->type === $type && $this->value === $value;
    }
}
