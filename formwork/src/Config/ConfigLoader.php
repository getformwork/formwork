<?php

namespace Formwork\Config;

use Formwork\Http\Request;
use Formwork\Parsers\Php;
use Formwork\Utils\FileSystem;
use UnexpectedValueException;

/**
 * @since 3.0.0
 */
final class ConfigLoader
{
    /**
     * Config cache path, relative to the installation root
     */
    private const string CACHE_PATH = '/cache/config/';

    public function __construct(
        private Request $request,
        private string $rootPath,
        private string $systemPath,
    ) {}

    /**
     * Load the config from the cache, if it is fresh, or from the config files
     */
    public function load(): Config
    {
        $cacheFile = $this->getConfigCacheFile();

        $cache = $cacheFile !== null && $this->validateConfigCacheFile($cacheFile) ? $this->readConfigCache($cacheFile) : null;

        if ($cache !== null) {
            $config = new Config($cache, resolved: true);
        } else {
            $config = new Config();

            $config->loadFromPath($this->systemPath . '/config/');
            $config->loadFromPath($this->rootPath . '/site/config/');

            if (FileSystem::isDirectory($pluginsConfigPath = $this->rootPath . '/site/config/plugins/', assertExists: false)) {
                $config->loadFromPath($pluginsConfigPath, 'plugins');
            }

            $config->resolve([
                '%ROOT_PATH%'   => $this->rootPath,
                '%SYSTEM_PATH%' => $this->systemPath,
            ]);

            if (PHP_SAPI !== 'cli' && $cacheFile !== null) {
                Php::encodeToFile([
                    'rootPath'   => $this->rootPath,
                    'systemPath' => $this->systemPath,
                    'config'     => $config->toArray(),
                ], $cacheFile);
            }
        }

        return $config;
    }

    /**
     * Clear config cache
     *
     * @internal
     */
    public static function clearCache(string $rootPath): void
    {
        $cachePath = $rootPath . self::CACHE_PATH;

        FileSystem::delete($cachePath, recursive: true);
        FileSystem::createDirectory($cachePath, recursive: true);
    }

    private function getConfigCacheFile(): ?string
    {
        try {
            $host = $this->request->host();
        } catch (UnexpectedValueException) {
            return null;
        }

        $cachePath = $this->rootPath . self::CACHE_PATH;

        $cacheFile = FileSystem::joinPaths($cachePath, "config.{$host}.php");

        if (!FileSystem::isDirectory($cachePath, assertExists: false)) {
            FileSystem::createDirectory($cachePath, recursive: true);
        }

        return $cacheFile;
    }

    /**
     * Read the cached config, or return `null` if it was generated for another installation path
     *
     * The cached config contains resolved absolute paths, so it must not be reused after the installation is moved
     *
     * @return ?array<string, mixed>
     */
    private function readConfigCache(string $cacheFile): ?array
    {
        $cache = require $cacheFile;

        if (
            !is_array($cache)
            || ($cache['rootPath'] ?? null) !== $this->rootPath
            || ($cache['systemPath'] ?? null) !== $this->systemPath
            || !is_array($cache['config'] ?? null)
        ) {
            return null;
        }

        return $cache['config'];
    }

    private function validateConfigCacheFile(string $cacheFile): bool
    {
        return FileSystem::exists($cacheFile)
            && !FileSystem::directoryModifiedSince($this->rootPath . '/site/config/', FileSystem::lastModifiedTime($cacheFile))
            && !FileSystem::directoryModifiedSince($this->systemPath . '/config/', FileSystem::lastModifiedTime($cacheFile));
    }
}
