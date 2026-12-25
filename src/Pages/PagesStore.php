<?php

namespace Formwork\Pages;

use Formwork\Templates\Templates;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use RuntimeException;
use UnexpectedValueException;

/**
 * Files of the pages in a content directory
 *
 * The store only knows where the files are and what they contain: what the data mean is up to `PageContentType` and `Page`.
 * Paths are relative to the content directory, start and end with a separator, e.g. `/2-blog/hello-world/`.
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
     * Content files already read by absolute path, used until they change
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
     * Find the path of a page from its route, or return `null` if it does not exist
     *
     * Only the directories which lead to the page are read
     */
    public function find(string $route): ?string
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
     * @return list<string>
     */
    public function list(string $path = DIRECTORY_SEPARATOR, bool $recursive = true): array
    {
        return array_keys($this->scan($path, $recursive));
    }

    /**
     * Read the content of a page
     *
     * @param string|null $language Preferred language. If not available, the first one is used
     *
     * @return array{language: string|null, languages: list<string>, template: string, contentFile: ContentFile|null}
     *
     * @phpstan-impure
     */
    public function read(string $path, ?string $language): array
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
     * It is based on the status of all the content files, so that the ones edited in place by other programs are detected too
     *
     * @phpstan-impure
     */
    public function revision(): ?string
    {
        // Pages depend on the available templates too
        $status = implode(':', $this->templates->keys()) . "\n";
        $now = time();

        foreach ($this->scan() as $path => $files) {
            foreach ($files as $file) {
                $stat = @stat($this->directory($path) . $file);

                if ($stat === false || !$this->isStable($stat, $now)) {
                    return null;
                }

                $status .= "{$path}{$file}:{$this->describeStatus($stat)}\n";
            }
        }

        return hash('sha256', $status);
    }

    /**
     * Write the content of a page, moving its directory if the path changes
     *
     * The content file in the same language is replaced, also if it has another template. The other ones are left as they are
     *
     * @param array<string, mixed> $frontmatter
     * @param string|null          $from        Current path of the page, or `null` if it is new
     */
    public function write(string $path, string $template, ?string $language, array $frontmatter, string $content, ?string $from = null): void
    {
        clearstatcache();

        $directory = $this->directory($path);
        $filename = $template . ($language !== null ? ".{$language}" : '') . $this->extension;
        $previousFilename = $from !== null ? $this->contentFiles($from)[$language ?? '']['filename'] ?? null : null;

        if ($from !== null && $from !== $path) {
            FileSystem::moveDirectory($this->directory($from), $directory, overwrite: FileSystem::isEmptyDirectory($directory, assertExists: false));
        } elseif (!FileSystem::isDirectory($directory, assertExists: false)) {
            FileSystem::createDirectory($directory, recursive: true);
        }

        if ($previousFilename !== null && $previousFilename !== $filename) {
            FileSystem::delete($directory . $previousFilename);
        }

        FileSystem::write($directory . $filename, ContentFile::format($frontmatter, $content));
        FileSystem::touch($this->path);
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
     * List the content files and the subdirectories of a directory, reading it only if it has changed since the last time
     *
     * @return array{status: string, files: list<string>, directories: list<string>}
     */
    private function listDirectory(string $path): array
    {
        $directory = $this->directory($path);
        $list = ['status' => '', 'files' => [], 'directories' => []];

        // The status is read before the contents: if they change in the meantime, the directory will be read again
        $now = time();
        $stat = @stat($directory);

        if ($stat !== false) {
            $list['status'] = $this->describeStatus($stat);

            if (($this->directories[$path]['status'] ?? null) === $list['status']) {
                return $this->directories[$path];
            }
        }

        unset($this->directories[$path]);

        // The directory may have been deleted in the meantime
        if ($stat === false) {
            return $list;
        }

        foreach (FileSystem::listContents($directory) as $item) {
            if (str_ends_with($item, $this->extension) && FileSystem::isFile($directory . $item, assertExists: false)) {
                $list['files'][] = $item;
            } elseif (FileSystem::isDirectory($directory . $item, assertExists: false)) {
                $list['directories'][] = $item;
            }
        }

        if ($this->isStable($stat, $now)) {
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
        $now = time();
        $stat = @stat($file);

        // The file may have been deleted in the meantime
        if ($stat === false) {
            return null;
        }

        $status = $this->describeStatus($stat);

        if (($this->contentFiles[$file]['status'] ?? null) === $status) {
            return $this->contentFiles[$file]['contentFile'];
        }

        unset($this->contentFiles[$file]);

        try {
            $contentFile = new ContentFile($file);
        } catch (UnexpectedValueException) {
            $contentFile = null;
        }

        if ($this->isStable($stat, $now)) {
            $this->contentFiles[$file] = ['status' => $status, 'contentFile' => $contentFile];
        }

        return $contentFile;
    }

    /**
     * Return whether other changes would be detected, as times have a resolution of one second
     *
     * @param array<int|string, int> $stat
     */
    private function isStable(array $stat, int $now): bool
    {
        return $stat['ctime'] < $now && $stat['mtime'] !== $now;
    }

    /**
     * Get a string which changes when a file or a directory does
     *
     * @param array<int|string, int> $stat
     */
    private function describeStatus(array $stat): string
    {
        return "{$stat['mtime']}:{$stat['ctime']}:{$stat['size']}:{$stat['ino']}";
    }
}
