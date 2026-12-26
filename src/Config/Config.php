<?php

namespace Formwork\Config;

use Formwork\Config\Exceptions\ConfigLoadingException;
use Formwork\Config\Exceptions\ConfigResolutionException;
use Formwork\Config\Exceptions\UnresolvedConfigException;
use Formwork\Data\Contracts\ArraySerializable;
use Formwork\Parsers\Yaml;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use UnexpectedValueException;

/**
 * Stores configuration values and reads them with dot notation
 */
class Config implements ArraySerializable
{
    /**
     * Regex pattern for config interpolation
     */
    protected const string INTERPOLATION_REGEX = '/(\\\)?\$\{([%a-z._]+)\}/i';

    /**
     * @param array<string, mixed> $config
     */
    final public function __construct(
        protected array $config = [],
        protected bool $resolved = false,
    ) {}

    /**
     * Check if a key exists in the config
     */
    public function has(string $key): bool
    {
        return Arr::has($this->config, $key);
    }

    /**
     * Check if multiple keys exist in the config
     *
     * @param list<string> $keys
     *
     * @since 2.3.0
     */
    public function hasMultiple(array $keys): bool
    {
        return array_all($keys, fn(string $key) => $this->has($key));
    }

    /**
     * Get a value from the config
     *
     * @throws UnresolvedConfigException If the config has not been resolved
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (!$this->resolved) {
            throw new UnresolvedConfigException('Unresolved config');
        }
        return Arr::get($this->config, $key, $default);
    }

    /**
     * Get a string value from the config
     *
     * @throws UnexpectedValueException If the config value is not a string
     *
     * @since 2.4.0
     */
    public function getString(string $key, ?string $default = null): string
    {
        $value = $this->get($key, $default);
        if (!is_string($value)) {
            throw new UnexpectedValueException(sprintf('Config value for key "%s" is not a string, got %s', $key, get_debug_type($value)));
        }
        return $value;
    }

    /**
     * Get a boolean value from the config
     *
     * @param ?bool $default Value returned if the key does not exist
     *
     * @throws UnexpectedValueException If the config value is not a boolean
     *
     * @since 2.4.0
     */
    public function getBool(string $key, ?bool $default = null): bool
    {
        $value = $this->get($key, $default);
        if (!is_bool($value)) {
            throw new UnexpectedValueException(sprintf('Config value for key "%s" is not a boolean, got %s', $key, get_debug_type($value)));
        }
        return $value;
    }

    /**
     * Get an integer value from the config
     *
     * @throws UnexpectedValueException If the config value is not an integer
     *
     * @since 2.4.0
     */
    public function getInt(string $key, ?int $default = null): int
    {
        $value = $this->get($key, $default);
        if (!is_int($value)) {
            throw new UnexpectedValueException(sprintf('Config value for key "%s" is not an integer, got %s', $key, get_debug_type($value)));
        }
        return $value;
    }

    /**
     * Get a float value from the config
     *
     * @throws UnexpectedValueException If the config value is not a float
     *
     * @since 2.4.0
     */
    public function getFloat(string $key, ?float $default = null): float
    {
        $value = $this->get($key, $default);
        if (!is_float($value)) {
            throw new UnexpectedValueException(sprintf('Config value for key "%s" is not a float, got %s', $key, get_debug_type($value)));
        }
        return $value;
    }

    /**
     * Get an array value from the config
     *
     * @param ?array<mixed> $default
     *
     * @throws UnexpectedValueException If the config value is not an array
     *
     * @return array<mixed>
     *
     * @since 2.4.0
     */
    public function getArray(string $key, ?array $default = null): array
    {
        $value = $this->get($key, $default);
        if (!is_array($value)) {
            throw new UnexpectedValueException(sprintf('Config value for key "%s" is not an array, got %s', $key, get_debug_type($value)));
        }
        return $value;
    }

    /**
     * Get multiple values from the config
     *
     * @param list<string> $keys
     *
     * @throws UnresolvedConfigException If the config has not been resolved
     *
     * @return array<string, mixed>
     *
     * @since 2.3.0
     */
    public function getMultiple(array $keys, mixed $default = null): array
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $this->get($key, $default);
        }
        return $values;
    }

    /**
     * Set a value in the config
     *
     * @since 2.3.0
     */
    public function set(string $key, mixed $value): void
    {
        Arr::set($this->config, $key, $value);
    }

    /**
     * Set multiple values in the config
     *
     * @param array<string, mixed> $values
     *
     * @since 2.3.0
     */
    public function setMultiple(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value);
        }
    }

    /**
     * Load the config files from a path
     */
    public function loadFromPath(string $path, ?string $prefix = null): void
    {
        foreach (FileSystem::listFiles($path) as $file) {
            $this->loadFile(FileSystem::joinPaths($path, $file), $prefix);
        }
    }

    /**
     * Load a config file
     *
     * @throws ConfigLoadingException If the config file does not exist or has an unsupported type
     */
    public function loadFile(string $path, ?string $prefix = null): void
    {
        if (!FileSystem::isFile($path, assertExists: false)) {
            throw new ConfigLoadingException(sprintf('Config file "%s" does not exist', $path));
        }

        $name = Str::toCamelCase(FileSystem::name($path));
        $extension = FileSystem::extension($path);

        switch ($extension) {
            case 'php':
                $data = (array) include $path;
                break;

            case 'yaml':
                $data = (array) Yaml::parseFile($path);
                break;

            default:
                throw new ConfigLoadingException(sprintf('Unsupported config file type "%s"', $extension));
        }

        $key = $prefix !== null ? "{$prefix}.{$name}" : $name;
        $this->config = Arr::extend($this->config, Arr::undot([$key => $data]));
    }

    /**
     * Resolve the config values with the given variables
     *
     * @param array<string, string> $vars
     *
     * @throws ConfigResolutionException If a config value cannot be resolved with undefined key or non-string value
     */
    public function resolve(array $vars = []): void
    {
        $this->config = $this->resolveValues($this->config, $vars);
        $this->resolved = true;
    }

    /**
     * Escape the references in the given values, so that they are kept literally when the config is resolved
     *
     * @template TKey of array-key
     *
     * @param array<TKey, mixed> $values
     *
     * @return array<TKey, mixed>
     *
     * @since 3.0.0
     */
    public static function escapeValues(array $values): array
    {
        array_walk_recursive($values, function (&$value): void {
            if (is_string($value)) {
                $value = (string) preg_replace(self::INTERPOLATION_REGEX, '\\\$0', $value);
            }
        });
        return $values;
    }

    /**
     * Resolve values which are not in the config, like the defaults of a plugin
     *
     * @param array<array-key, mixed> $values
     * @param array<string, string>   $vars
     *
     * @throws ConfigResolutionException If a value cannot be resolved with undefined key or non-string value
     *
     * @return array<array-key, mixed>
     *
     * @since 3.0.0
     */
    public function resolveValues(array $values, array $vars = []): array
    {
        $resolving = [];

        // References are looked up in the config as it is and resolved recursively,
        // so they work regardless of the order in which keys are defined
        $resolve = function (string $value) use (&$resolve, &$resolving, $vars): string {
            return (string) preg_replace_callback(self::INTERPOLATION_REGEX, function (array $matches) use (&$resolve, &$resolving, $vars): string {
                [, $escape, $key] = $matches;

                if (is_string($escape)) {
                    return '${' . $key . '}';
                }

                $isConfigKey = Arr::has($this->config, $key);

                if (!$isConfigKey && !Arr::has($vars, $key)) {
                    throw new ConfigResolutionException(sprintf('Cannot resolve a config value with undefined key or variable "%s"', $key));
                }

                $referenced = $isConfigKey ? Arr::get($this->config, $key) : Arr::get($vars, $key);

                if (!is_string($referenced)) {
                    throw new ConfigResolutionException(sprintf('Cannot resolve a config value with non-string "%s"', $key));
                }

                if (!$isConfigKey || $this->resolved) {
                    return $referenced;
                }

                if (isset($resolving[$key])) {
                    throw new ConfigResolutionException(sprintf('Cannot resolve a config value with circular reference "%s"', $key));
                }

                $resolving[$key] = true;

                try {
                    return $resolve($referenced);
                } finally {
                    unset($resolving[$key]);
                }
            }, $value, flags: PREG_UNMATCHED_AS_NULL);
        };

        array_walk_recursive($values, static function (mixed &$value) use ($resolve): void {
            if (is_string($value)) {
                $value = $resolve($value);
            }
        });

        return $values;
    }

    /**
     * Get the config as an array
     *
     * @throws UnresolvedConfigException If the config has not been resolved
     */
    public function toArray(): array
    {
        if (!$this->resolved) {
            throw new UnresolvedConfigException('Unresolved config');
        }
        return $this->config;
    }

    public static function fromArray(array $data): static
    {
        $static = new static($data['config']);
        $static->resolved = true;
        return $static;
    }
}
