<?php

namespace Formwork\Files;

use Closure;
use Formwork\Config\Config;
use Formwork\Parsers\Exceptions\ParseException;
use Formwork\Parsers\Yaml;
use Formwork\Services\Container;
use Formwork\Utils\FileSystem;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Creates files, or images depending on their MIME type, with their metadata
 */
final class FileFactory
{
    /**
     * @param array<string, array{class-string, string}|class-string> $associations
     */
    public function __construct(
        private readonly Container $container,
        private readonly Config $config,
        private array $associations = [],
    ) {}

    /**
     * Create a new File instance
     *
     * The class associated to the MIME type, or its factory method, gets the path as `$path` and the metadata as `$data`
     *
     * @throws RuntimeException If the class associated to the MIME type does not extend `File`
     */
    public function make(string $path): File
    {
        $mimeType = FileSystem::mimeType($path);

        $class = $this->associations[$mimeType] ?? File::class;

        if (is_array($class)) {
            [$class, $method] = $class;
        }

        $metadataFile = $path . $this->config->getString('system.files.metadataExtension');

        $parameters = [
            'path' => $path,
            'data' => FileSystem::exists($metadataFile) ? $this->readMetadata($metadataFile) : [],
        ];

        $class = $this->container->build($class, $parameters);

        $instance = isset($method)
            ? $this->container->call(Closure::fromCallable($class->{$method}(...)), $parameters)
            : $class;

        if (!$instance instanceof File) {
            throw new RuntimeException(sprintf('Invalid object of type %s, only instances of %s are allowed', get_debug_type($instance), File::class));
        }

        return $instance;
    }

    /**
     * Create the files of a directory with an allowed extension, sorted by name
     *
     * @param string|null $ignoredExtension Extension of the files to leave out, even if it is allowed
     *
     * @since 3.0.0
     */
    public function makeFromDirectory(string $path, ?string $ignoredExtension = null): FileCollection
    {
        $files = [];

        if (FileSystem::isDirectory($path, assertExists: false)) {
            $metadataExtension = $this->config->getString('system.files.metadataExtension');
            $extensions = array_diff($this->config->getArray('system.files.allowedExtensions', []), [$ignoredExtension]);

            foreach (FileSystem::listFiles($path) as $file) {
                if (!str_ends_with($file, $metadataExtension) && in_array('.' . FileSystem::extension($file), $extensions, true)) {
                    $files[] = $this->make(FileSystem::joinPaths($path, $file));
                }
            }
        }

        return new FileCollection($files)->sort();
    }

    /**
     * Read the metadata of a file, which are ignored if not valid
     *
     * @return array<string, mixed>
     */
    private function readMetadata(string $path): array
    {
        try {
            return (array) Yaml::parseFile($path);
        } catch (ParseException $e) {
            try {
                $this->container->get(LoggerInterface::class)->warning('File metadata ignored: {reason}', ['reason' => $e->getMessage()]);
            } catch (Throwable) {
                // Invalid metadata should not bring the site down, even if the log cannot be written
            }

            return [];
        }
    }
}
