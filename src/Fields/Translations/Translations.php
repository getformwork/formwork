<?php

namespace Formwork\Fields\Translations;

use Formwork\Translations\Translation;
use Formwork\Translations\Translations as TranslationsService;
use Formwork\Utils\Str;
use InvalidArgumentException;

/**
 * Translates the properties of fields and layouts, such as labels
 */
trait Translations
{
    protected Translation $translation;

    /**
     * Translations whose current translation is used
     */
    protected TranslationsService $translations;

    /**
     * Set the translation
     */
    public function setTranslation(Translation $translation): void
    {
        $this->translation = $translation;
    }

    /**
     * Set the translations whose current translation is used, also when it changes after
     *
     * @since 2.5.0
     */
    public function setTranslations(TranslationsService $translations): void
    {
        $this->translations = $translations;
    }

    /**
     * Get the translation in use, if any
     */
    protected function translation(): ?Translation
    {
        if (isset($this->translations)) {
            return $this->translations->getCurrent();
        }

        return $this->translation ?? null;
    }

    /**
     * Translate a value
     */
    protected function translate(mixed $value): mixed
    {
        if (($translation = $this->translation()) === null) {
            return $value;
        }

        $language = $translation->code();

        if (is_array($value)) {
            if (isset($value[$language])) {
                $value = $value[$language];
            }
        } elseif (!is_string($value)) {
            return $value;
        }

        // Safe interpolation (returns the placeholder if translation is not found)
        $interpolate = fn($value) => is_string($value)
            ? Str::interpolate($value, function (string $key) use ($translation) {
                try {
                    return $translation->translate($key);
                } catch (InvalidArgumentException) {
                    return '{{' . $key . '}}';
                }
            })
            : $value;

        if (is_array($value)) {
            array_walk_recursive($value, function (&$item) use ($interpolate): void {
                $item = $interpolate($item);
            });
            return $value;
        }

        return $interpolate($value);
    }
}
