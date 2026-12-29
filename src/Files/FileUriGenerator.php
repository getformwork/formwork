<?php

namespace Formwork\Files;

use Closure;
use Formwork\Config\Config;
use Formwork\Files\Exceptions\FileUriGenerationException;
use Formwork\Http\Request;
use Formwork\Router\UriGenerator;
use Formwork\Utils\Path;
use Formwork\Utils\Uri;
use RuntimeException;

/**
 * Generates the URIs of files from their path
 */
class FileUriGenerator
{
    /**
     * Functions giving the URI of the files in other directories, by path
     *
     * @var array<string, Closure(File): string>
     */
    protected array $generators = [];

    public function __construct(
        protected readonly Config $config,
        protected readonly Request $request,
        protected readonly UriGenerator $uriGenerator,
    ) {}

    /**
     * Add the function giving the URI of the files in a directory, e.g. the one of a plugin
     *
     * @param Closure(File): string $generator
     *
     * @since 3.0.0
     */
    public function add(string $path, Closure $generator): void
    {
        $this->generators[$path] = $generator;
    }

    /**
     * Generate the URI for the given file
     *
     * @throws FileUriGenerationException If the file is in a directory with no URI
     * @throws RuntimeException           If the ordering numbers cannot be removed from the path due to a regex error
     */
    public function generate(File $file): string
    {
        $path = $file->path();

        if (Path::isRelativeTo($path, $this->config->getString('system.files.paths.site'))) {
            return $this->uriGenerator->route('files', ['name' => rawurlencode(basename($path))]);
        }

        if (Path::isRelativeTo($path, $this->config->getString('system.images.processPath'))) {
            return $this->uriGenerator->route('assets', ['type' => 'images', 'id' => basename(dirname($path)), 'name' => rawurlencode(basename($path))]);
        }

        if (Path::isRelativeTo($path, $contentPath = $this->config->getString('system.pages.path'))) {
            $uriPath = preg_replace('~[/\\\](\d+-)~', '/', Path::join(['/', Path::makeRelative(dirname($path), $contentPath)]))
                ?? throw new RuntimeException(sprintf('Replacement failed with error: %s', preg_last_error_msg()));
            return $this->uriGenerator->path(Path::join([$uriPath, rawurlencode(basename($path))]));
        }

        foreach ($this->generators as $generatorPath => $generator) {
            if (Path::isRelativeTo($path, $generatorPath)) {
                return $generator($file);
            }
        }

        throw new FileUriGenerationException(sprintf('Cannot generate uri for "%s": missing file generator', $file->name()));
    }

    public function generateAbsolute(File $file): string
    {
        return Uri::resolveRelative($this->generate($file), $this->request->absoluteUri());
    }
}
