<?php

namespace Formwork\Languages;

use InvalidArgumentException;

/**
 * Manages the available, default and current languages of the site
 */
class Languages
{
    /**
     * Array containing available languages
     */
    protected readonly LanguageCollection $available;

    /**
     * Default language
     */
    protected ?Language $default = null;

    /**
     * Current language
     */
    protected ?Language $current = null;

    /**
     * Requested language
     */
    protected ?Language $requested = null;

    /**
     * Preferred language
     */
    protected ?Language $preferred = null;

    /**
     * @param array{available?: array<string>, default?: Language|string|null, current?: Language|string|null, requested?: Language|string|null, preferred?: Language|string|null} $options
     */
    public function __construct(array $options = [])
    {
        $this->available = new LanguageCollection($options['available'] ?? []);

        $this->default = $this->resolveLanguage($options['default'] ?? null);

        $this->current = $this->resolveLanguage($options['current'] ?? $this->default);

        $this->requested = $this->resolveLanguage($options['requested'] ?? null);

        $this->preferred = $this->resolveLanguage($options['preferred'] ?? null);
    }

    /**
     * Get the available languages
     */
    public function available(): LanguageCollection
    {
        return $this->available;
    }

    /**
     * Get the default language
     */
    public function default(): ?Language
    {
        return $this->default;
    }

    /**
     * Get the current language
     */
    public function current(): ?Language
    {
        return $this->current;
    }

    /**
     * Set the current language from the code of an available one
     *
     * @throws InvalidArgumentException If the language is not available
     *
     * @since 3.0.0
     */
    public function setCurrent(string $code): void
    {
        $this->current = $this->available->get($code) ?? throw new InvalidArgumentException(sprintf('Unavailable language "%s"', $code));
    }

    /**
     * Get the requested language
     */
    public function requested(): ?Language
    {
        return $this->requested;
    }

    /**
     * Get the preferred language
     */
    public function preferred(): ?Language
    {
        return $this->preferred;
    }

    /**
     * Check if the current language is the default one
     */
    public function isDefault(): bool
    {
        return $this->current === $this->default;
    }

    /**
     * Check if there are multiple languages available
     */
    public function hasMultiple(): bool
    {
        return count($this->available) > 1;
    }

    /**
     * Get the proper `Language` instance
     */
    protected function resolveLanguage(Language|string|null $language): ?Language
    {
        if ($language instanceof Language) {
            return $language;
        }
        if (is_string($language)) {
            return $this->available->get($language);
        }
        return null;
    }
}
