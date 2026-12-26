<?php

namespace Formwork\Pages;

use Formwork\Content\FileStatus;
use Formwork\Templates\Templates;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Reads and writes the files of the pages in a content directory
 *
 * Paths are relative to the content directory and start and end with a separator, e.g. `/2-blog/hello-world/`
 *
 * @internal
 *
 * @since 3.0.0
 */
final class PagesStore
{
    /**
     * Content files and subdirectories by directory path, used until the directory changes
     *
     * @var array<string, array{status: string, files: list<string>, directories: list<string>}>
     */
    private array $directories = [];

    /**
     * Get the content files of a page by language, or by an empty string if without a language
     *
     * @var array<string, array{status: string, contentFile: ContentFile|null}>
     */
    private array $contentFiles = [];

    /**
     * Paths already found by route
     *
     * @var array<string, string>
     */
    private array $paths = [];

    /**
     * Path of the content directory, without the trailing separator
     */
    private readonly string $path;

    /**
     * @param string $extension Extension of the content files, including the dot
     */
    public function __construct(
        string $path,
        private readonly string $extension,
        private readonly Templates $templates,
    ) {
        $this->path = Str::removeEnd(FileSystem::normalizePath($path), DIRECTORY_SEPARATOR);
    }

    /**
     * Get the path of a page from its route, or return `null` if it does not exist
     */
    public function routeToPath(string $route): ?string
    {
        clearstatcache();

        $path = $this->paths[$route] ?? null;

        // Routes are obtained from the paths, so a path already found is right as long as it exists
        if ($path !== null && FileSystem::isDirectory($this->directory($path), assertExists: false)) {
            return $path;
        }

        $path = DIRECTORY_SEPARATOR;

        foreach (explode('/', trim($route, '/')) as $slug) {
            $directory = array_find(
                $this->listDirectory($path)['directories'],
                fn(string $directory): bool => preg_replace(Page::NUM_REGEX, '', $directory) === $slug
                    && !FileSystem::isEmptyDirectory($this->directory($path . $directory), assertExists: false),
            );

            if ($directory === null) {
                return null;
            }

            $path .= $directory . DIRECTORY_SEPARATOR;
        }

        return $this->paths[$route] = $path;
    }

    /**
     * Get the paths of the pages under the given one, in their order
     *
     * Directories starting with `_` or without content files are skipped
     *
     * @param bool $recursive Whether to get also the pages at the lower levels
     *
     * @return list<string>
     */
    public function list(string $path = DIRECTORY_SEPARATOR, bool $recursive = true): array
    {
        return array_keys($this->scan($path, $recursive));
    }

    /**
     * Get the content of a page
     *
     * @param string|null $language Preferred language. If not available, the first one is used
     *
     * @return array{language: string|null, languages: list<string>, template: string, contentFile: ContentFile|null}
     *
     * @phpstan-impure
     */
    public function find(string $path, ?string $language): array
    {
        clearstatcache();

        $files = $this->contentFiles($path);
        $selected = $files !== [] ? $files[$language ?? ''] ?? $files[min(array_keys($files))] : null;
        $file = $selected !== null ? $this->directory($path) . $selected['filename'] : null;

        return [
            'language'    => $selected['language'] ?? null,
            'languages'   => array_values(array_filter(array_keys($files), static fn(string $language): bool => $language !== '')),
            'template'    => $selected['template'] ?? 'default',
            'contentFile' => $file !== null ? $this->contentFile($file) : null,
        ];
    }

    /**
     * Get the data of a page which are obtained from its path
     *
     * @return array{relativePath: string, route: string, parent: string, slug: string, num: int|null}
     */
    public function describe(string $path): array
    {
        $route = self::pathToRoute($path);

        return [
            'relativePath' => $path,
            'route'        => $route,
            'parent'       => Str::append(Path::dirname($route), '/'),
            'slug'         => Path::basename($route),
            'num'          => preg_match(Page::NUM_REGEX, Path::basename($path), $matches) ? (int) $matches[1] : null,
        ];
    }

    /**
     * Get the route of a page from its path
     */
    public static function pathToRoute(string $path): string
    {
        $route = preg_replace('~[/\\\](\d+-)~', '/', $path)
            ?? throw new RuntimeException(sprintf('Replacement failed with error: %s', preg_last_error_msg()));

        return Uri::normalize(Str::append($route, '/'));
    }

    /**
     * Get a string which changes every time the pages do, or `null` if the changes cannot be detected at the moment
     *
     * @phpstan-impure
     */
    public function revision(): ?string
    {
        // Pages depend on the available templates too
        $status = implode(':', $this->templates->keys()) . "\n";

        foreach ($this->scan() as $path => $files) {
            foreach ($files as $file) {
                $fileStatus = FileStatus::read($this->directory($path) . $file);

                if ($fileStatus === null || !$fileStatus->isStable) {
                    return null;
                }

                $status .= "{$path}{$file}:{$fileStatus->value}\n";
            }
        }

        return hash('sha256', $status);
    }

    /**
     * Check if the directory of a page exists
     *
     * @phpstan-impure
     */
    public function exists(string $path): bool
    {
        clearstatcache();

        return FileSystem::isDirectory($this->directory($path), assertExists: false);
    }

    /**
     * Add a new page
     *
     * @param array<string, mixed> $frontmatter
     *
     * @throws InvalidArgumentException If the page already exists
     */
    public function insert(string $path, string $template, ?string $language, array $frontmatter, string $content): void
    {
        $directory = $this->directory($path);

        if (!$this->exists($path)) {
            FileSystem::createDirectory($directory, recursive: true);
        } elseif (!FileSystem::isEmptyDirectory($directory)) {
            throw new InvalidArgumentException(sprintf('Page "%s" already exists', $path));
        }

        $this->write($path, $this->filename($template, $language), $frontmatter, $content);
    }

    /**
     * Replace the content of a page in the given language, moving its directory if the path changes
     *
     * The content in the other languages is left as it is
     *
     * @param array<string, mixed> $frontmatter
     * @param string|null          $newPath     Path to move the page to, or `null` to leave it where it is
     *
     * @throws InvalidArgumentException If the page does not exist
     */
    public function update(string $path, string $template, ?string $language, array $frontmatter, string $content, ?string $newPath = null): void
    {
        if (!$this->exists($path)) {
            throw new InvalidArgumentException(sprintf('Page "%s" not found', $path));
        }

        $newPath ??= $path;
        $directory = $this->directory($newPath);
        $filename = $this->filename($template, $language);
        $previousFilename = $this->contentFiles($path)[$language ?? '']['filename'] ?? null;

        if ($newPath !== $path) {
            FileSystem::moveDirectory($this->directory($path), $directory, overwrite: FileSystem::isEmptyDirectory($directory, assertExists: false));
        }

        if ($previousFilename !== null && $previousFilename !== $filename) {
            FileSystem::delete($directory . $previousFilename);
        }

        $this->write($newPath, $filename, $frontmatter, $content);
    }

    /**
     * Copy the files of a page to another one, except for the content files
     */
    public function copyFiles(string $from, string $to): void
    {
        foreach (FileSystem::listFiles($this->directory($from)) as $file) {
            if (!str_ends_with($file, $this->extension)) {
                FileSystem::copy($this->directory($from) . $file, $this->directory($to) . $file);
            }
        }
    }

    /**
     * Delete the directory of a page, or only the content file with the given name
     */
    public function delete(string $path, ?string $filename = null): void
    {
        FileSystem::delete($this->directory($path) . $filename, recursive: $filename === null);
        FileSystem::touch($this->path);
    }

    /**
     * Get the absolute path of a directory
     */
    public function directory(string $path): string
    {
        return $this->path . $path;
    }

    /**
     * Get the name of the content file with the given template and language
     */
    private function filename(string $template, ?string $language): string
    {
        return $template . ($language !== null ? ".{$language}" : '') . $this->extension;
    }

    /**
     * Write a content file and touch the content directory, to let the changes be detected
     *
     * @param array<string, mixed> $frontmatter
     */
    private function write(string $path, string $filename, array $frontmatter, string $content): void
    {
        FileSystem::write($this->directory($path) . $filename, ContentFile::format($frontmatter, $content));
        FileSystem::touch($this->path);
    }

    /**
     * Find the directories of the pages in the given path and their content files
     *
     * @return array<string, list<string>>
     */
    private function scan(string $path = DIRECTORY_SEPARATOR, bool $recursive = true): array
    {
        clearstatcache();

        $pages = [];
        $paths = $this->listPages($path);

        while (($path = array_pop($paths)) !== null) {
            if (($files = $this->listDirectory($path)['files']) !== []) {
                $pages[$path] = $files;
            }

            if ($recursive) {
                array_push($paths, ...$this->listPages($path));
            }
        }

        uksort($pages, strnatcasecmp(...));

        return $pages;
    }

    /**
     * Get the paths of the subdirectories of a directory, without the ones starting with `_`
     *
     * @return list<string>
     */
    private function listPages(string $path): array
    {
        $paths = [];

        foreach ($this->listDirectory($path)['directories'] as $directory) {
            if (!str_starts_with($directory, '_')) {
                $paths[] = $path . $directory . DIRECTORY_SEPARATOR;
            }
        }

        return $paths;
    }

    /**
     * List the content files and the subdirectories of a directory
     *
     * @return array{status: string, files: list<string>, directories: list<string>}
     */
    private function listDirectory(string $path): array
    {
        $directory = $this->directory($path);
        $list = ['status' => '', 'files' => [], 'directories' => []];

        $fileStatus = FileStatus::read($directory);

        if ($fileStatus !== null) {
            $list['status'] = $fileStatus->value;

            if (($this->directories[$path]['status'] ?? null) === $list['status']) {
                return $this->directories[$path];
            }
        }

        unset($this->directories[$path]);

        // The directory may have been deleted in the meantime
        if ($fileStatus === null) {
            return $list;
        }

        foreach (FileSystem::listContents($directory) as $item) {
            if (str_ends_with($item, $this->extension) && FileSystem::isFile($directory . $item, assertExists: false)) {
                $list['files'][] = $item;
            } elseif (FileSystem::isDirectory($directory . $item, assertExists: false)) {
                $list['directories'][] = $item;
            }
        }

        if ($fileStatus->isStable) {
            $this->directories[$path] = $list;
        }

        return $list;
    }

    /**
     * Get the content files of a page by language, using an empty string for the one without a language
     *
     * @return array<string, array{language: string|null, filename: string, template: string}>
     */
    private function contentFiles(string $path): array
    {
        $files = [];

        foreach ($this->listDirectory($path)['files'] as $filename) {
            $name = FileSystem::name($filename);
            $language = '';

            if (preg_match('/^(.+)\.([a-z]+(?:-[a-z]+)?)$/', $name, $matches)) {
                // Parse double extension
                [, $name, $language] = $matches;
            }

            $hasTemplate = $this->templates->has($name);

            // Content files with a missing template are rendered with the default one,
            // unless there is another content file with an existing template for the same language
            if ($hasTemplate || !isset($files[$language])) {
                $files[$language] = [
                    'language' => $language !== '' ? $language : null,
                    'filename' => $filename,
                    'template' => $hasTemplate ? $name : 'default',
                ];
            }
        }

        return $files;
    }

    /**
     * Read a content file, only once until it changes
     *
     * @return ContentFile|null `null` if the file does not have a frontmatter
     */
    private function contentFile(string $file): ?ContentFile
    {
        $fileStatus = FileStatus::read($file);

        // The file may have been deleted in the meantime
        if ($fileStatus === null) {
            return null;
        }

        if (($this->contentFiles[$file]['status'] ?? null) === $fileStatus->value) {
            return $this->contentFiles[$file]['contentFile'];
        }

        unset($this->contentFiles[$file]);

        try {
            $contentFile = new ContentFile($file);
        } catch (UnexpectedValueException) {
            $contentFile = null;
        }

        if ($fileStatus->isStable) {
            $this->contentFiles[$file] = ['status' => $fileStatus->value, 'contentFile' => $contentFile];
        }

        return $contentFile;
    }
}
