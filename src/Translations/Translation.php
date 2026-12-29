<?php

namespace Formwork\Translations;

use Formwork\Utils\Arr;
use Formwork\Utils\Str;
use InvalidArgumentException;
use Stringable;

/**
 * Holds the translated strings of a language and returns them by key
 */
class Translation
{
    protected ?Translation $fallback = null;

    /**
     * @param array<string, list<string>|string> $data
     */
    public function __construct(
        protected readonly string $code,
        protected readonly array $data,
    ) {}

    /**
     * Set the fallback translation
     */
    public function setFallback(?Translation $fallbackTranslation): void
    {
        $this->fallback = $fallbackTranslation;
    }

    /**
     * Get the translation language code
     */
    public function code(): string
    {
        return $this->code;
    }

    /**
     * Check if a language string is set
     */
    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    /**
     * Return a formatted language string
     *
     * @throws InvalidArgumentException If the language string key is invalid and no fallback is available
     */
    public function translate(string $key, int|float|string|Stringable ...$arguments): string
    {
        if ($this->has($key)) {
            $value = $this->data[$key];
            if (is_string($value)) {
                if ($arguments !== []) {
                    return sprintf($value, ...$arguments);
                }
                return $value;
            }
        }

        if ($this->fallback !== null && $this->fallback->code() !== $this->code) {
            return $this->fallback->translate($key, ...$arguments);
        }

        throw new InvalidArgumentException(sprintf('Invalid language string "%s"', $key));
    }

    /**
     * Return a string with the keys between `{{` and `}}` replaced by their language strings
     *
     * Invalid keys are left as they are
     *
     * @since 3.0.0
     */
    public function interpolate(string $string): string
    {
        return Str::interpolate($string, function (string $key): string {
            try {
                return $this->translate($key);
            } catch (InvalidArgumentException) {
                return '{{' . $key . '}}';
            }
        });
    }

    /**
     * Get the language strings of a key with multiple values (e.g. plural forms, weekdays, etc.)
     *
     * @throws InvalidArgumentException If the language string key is invalid and no fallback is available
     *
     * @return list<string>
     */
    public function getStrings(string $key): array
    {
        if ($this->has($key)) {
            return (array) $this->data[$key];
        }

        if ($this->fallback !== null && $this->fallback->code() !== $this->code) {
            return $this->fallback->getStrings($key);
        }

        throw new InvalidArgumentException(sprintf('Invalid language string "%s"', $key));
    }

    /**
     * Get all the language strings
     *
     * @return array<string, list<string>|string>
     *
     * @since 2.4.0
     */
    public function getAllStrings(): array
    {
        if ($this->fallback !== null && $this->fallback->code() !== $this->code) {
            return Arr::override($this->fallback->getAllStrings(), $this->data);
        }
        return $this->data;
    }
}
