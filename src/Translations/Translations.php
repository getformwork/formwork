<?php

namespace Formwork\Translations;

use Formwork\Config\Config;
use Formwork\Parsers\Yaml;
use Formwork\Utils\FileSystem;
use InvalidArgumentException;

/**
 * Loads the translations of all languages and retrieves them
 */
class Translations
{
    /**
     * Translations already created by language code
     *
     * @var array<string, Translation>
     */
    protected array $translations = [];

    /**
     * Paths of the translation files by language code
     *
     * @var array<string, list<string>>
     */
    protected array $paths = [];

    /**
     * Language code of the current translation
     */
    protected ?string $current = null;

    public function __construct(
        protected readonly Config $config,
    ) {}

    /**
     * Load a translation file
     */
    public function load(string $path): void
    {
        if (FileSystem::isReadable($path) && FileSystem::extension($path) === 'yaml') {
            $code = FileSystem::name($path);
            $this->paths[$code][] = $path;
            // Any translation can use the strings of the loaded file through the fallback
            $this->translations = [];
        }
    }

    /**
     * Load the translation files from a path
     */
    public function loadFromPath(string $path): void
    {
        foreach (FileSystem::listFiles($path) as $file) {
            $this->load(FileSystem::joinPaths($path, $file));
        }
    }

    /**
     * Check if a translation with the given code is available
     */
    public function has(string $code): bool
    {
        return isset($this->paths[$code]);
    }

    /**
     * Get a translation by code
     *
     * @param bool $fallbackIfInvalid Whether to get the fallback translation if the code is not available
     *
     * @throws InvalidArgumentException If the translation code is invalid and fallback is not requested
     */
    public function get(string $code, bool $fallbackIfInvalid = false): Translation
    {
        if (!$this->has($code)) {
            if ($fallbackIfInvalid) {
                return $this->getFallback();
            }
            throw new InvalidArgumentException(sprintf('Invalid translation code "%s"', $code));
        }

        if (isset($this->translations[$code])) {
            return $this->translations[$code];
        }

        $data = [];

        foreach ($this->paths[$code] as $file) {
            /**
             * @var array<string, list<string>|string>
             */
            $data = [...$data, ...Yaml::parseFile($file)];
        }

        $translation = new Translation($code, $data);

        if (($this->config->getString('system.translations.fallback')) !== $code) {
            $translation->setFallback($this->getFallback());
        }

        return $this->translations[$code] = $translation;
    }

    /**
     * Get multiple translations by code
     *
     * @param list<string> $codes
     * @param bool         $fallbackIfInvalid Whether to get the fallback translation for the codes which are not available
     *
     * @throws InvalidArgumentException If any of the translation codes is invalid and fallback is not requested
     *
     * @return array<string, Translation>
     *
     * @since 2.3.0
     */
    public function getMultiple(array $codes, bool $fallbackIfInvalid = false): array
    {
        $translations = [];
        foreach ($codes as $code) {
            $translations[$code] = $this->get($code, $fallbackIfInvalid);
        }
        return $translations;
    }

    /**
     * Get all the loaded translations
     *
     * @return array<string, Translation>
     *
     * @since 2.3.0
     */
    public function getAll(): array
    {
        return $this->getMultiple(array_keys($this->paths));
    }

    /**
     * Set the current translation from a language code
     */
    public function setCurrent(string $code): void
    {
        $this->current = $code;
    }

    /**
     * Get the current translation
     *
     * @throws InvalidArgumentException If the fallback translation code is invalid
     */
    public function getCurrent(): Translation
    {
        return $this->current !== null ? $this->get($this->current, true) : $this->getFallback();
    }

    /**
     * Get the fallback translation
     *
     * @throws InvalidArgumentException If the fallback translation code is invalid
     */
    public function getFallback(): Translation
    {
        $fallbackCode = $this->config->getString('system.translations.fallback');
        return $this->get($fallbackCode);
    }
}
