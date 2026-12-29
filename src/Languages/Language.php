<?php

namespace Formwork\Languages;

use Stringable;

/**
 * Represents a language with its code, name and native name
 */
class Language implements Stringable
{
    /**
     * Language name (in English)
     */
    protected ?string $name = null;

    /**
     * Language native name
     */
    protected ?string $nativeName = null;

    public function __construct(
        protected readonly string $code,
    ) {
        if (LanguageCodes::hasCode($code)) {
            $this->name = LanguageCodes::codeToName($code);
            $this->nativeName = LanguageCodes::codeToNativeName($code);
        }
    }

    public function __toString(): string
    {
        return $this->code;
    }

    /**
     * Get the language code
     */
    public function code(): string
    {
        return $this->code;
    }

    /**
     * Get the language name
     */
    public function name(): ?string
    {
        return $this->name;
    }

    /**
     * Get the language native name
     */
    public function nativeName(): ?string
    {
        return $this->nativeName;
    }
}
