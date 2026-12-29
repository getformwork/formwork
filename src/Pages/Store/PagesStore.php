<?php

namespace Formwork\Pages\Store;

use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Content\Store\Reader;
use Formwork\Pages\Page;
use Formwork\Parsers\Yaml;
use Formwork\Templates\Templates;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;
use Formwork\Utils\Str;
use Formwork\Utils\Uri;
use InvalidArgumentException;
use RuntimeException;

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
    private readonly Reader $reader;

    /**
     * Paths already found by route
     *
     * @var array<string, string>
     */
    private array $relativePaths = [];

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
        $this->reader = new Reader();
        $this->path = Str::removeEnd(FileSystem::normalizePath($path), DIRECTORY_SEPARATOR);
    }

    /**
     * Get the path of a page from its route, or return `null` if it does not exist
     */
    public function routeToPath(string $route): ?string
    {
        clearstatcache();

        $relativePath = $this->relativePaths[$route] ?? null;

        // Routes are obtained from the paths, so a path already found is right as long as it exists
        if ($relativePath !== null && FileSystem::isDirectory($this->absolutePath($relativePath), assertExists: false)) {
            return $relativePath;
        }

        $relativePath = DIRECTORY_SEPARATOR;

        foreach (explode('/', trim($route, '/')) as $slug) {
            $directory = array_find(
                $this->listDirectory($relativePath)['directories'],
                fn(string $directory): bool => preg_replace(Page::NUM_REGEX, '', $directory) === $slug
                    && !FileSystem::isEmptyDirectory($this->absolutePath($relativePath . $directory), assertExists: false),
            );

            if ($directory === null) {
                return null;
            }

            $relativePath .= $directory . DIRECTORY_SEPARATOR;
        }

        return $this->relativePaths[$route] = $relativePath;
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
    public function list(string $relativePath = DIRECTORY_SEPARATOR, bool $recursive = true): array
    {
        return array_keys($this->scan($relativePath, $recursive));
    }

    /**
     * Get the content of a page
     *
     * @param string|null $language Preferred language. If not available, the first one is used
     *
     * @throws InvalidContentException If the content file is not valid
     *
     * @return array{language: string|null, languages: list<string>, template: string, contentFile: ContentFile|null}
     *
     * @phpstan-impure
     */
    public function find(string $relativePath, ?string $language): array
    {
        clearstatcache();

        $files = $this->contentFiles($relativePath);
        $selected = $files !== [] ? $files[$language ?? ''] ?? $files[min(array_keys($files))] : null;
        $file = $selected !== null ? $this->absolutePath($relativePath) . $selected['filename'] : null;

        return [
            'language'    => $selected['language'] ?? null,
            'languages'   => array_values(array_filter(array_keys($files), static fn(string $language): bool => $language !== '')),
            'template'    => $selected['template'] ?? 'default',
            'contentFile' => $file !== null ? $this->reader->read($file, static fn(string $file): ContentFile => new ContentFile($file)) : null,
        ];
    }

    /**
     * Get the data of a page which are obtained from its path
     *
     * @return array{relativePath: string, route: string, parent: string, slug: string, num: int|null}
     */
    public function describe(string $relativePath): array
    {
        $route = self::pathToRoute($relativePath);

        return [
            'relativePath' => $relativePath,
            'route'        => $route,
            'parent'       => Str::append(Path::dirname($route), '/'),
            'slug'         => Path::basename($route),
            'num'          => preg_match(Page::NUM_REGEX, Path::basename($relativePath), $matches) ? (int) $matches[1] : null,
        ];
    }

    /**
     * Get a string which changes every time the pages do, or `null` if the changes cannot be detected at the moment
     *
     * @phpstan-impure
     */
    public function revision(): ?string
    {
        $files = [];

        foreach ($this->scan() as $relativePath => $filenames) {
            foreach ($filenames as $filename) {
                $files[] = $this->absolutePath($relativePath) . $filename;
            }
        }

        $revision = $this->reader->revision($files);

        // Pages depend on the available templates too
        return $revision !== null ? hash('sha256', implode(':', $this->templates->keys()) . "\n{$revision}") : null;
    }

    /**
     * Check if the directory of a page exists
     *
     * @phpstan-impure
     */
    public function exists(string $relativePath): bool
    {
        clearstatcache();

        return FileSystem::isDirectory($this->absolutePath($relativePath), assertExists: false);
    }

    /**
     * Add a new page
     *
     * @param array<string, mixed> $frontmatter
     *
     * @throws InvalidArgumentException If the page already exists
     */
    public function insert(string $relativePath, string $template, ?string $language, array $frontmatter, string $content): void
    {
        $directory = $this->absolutePath($relativePath);

        if (!$this->exists($relativePath)) {
            FileSystem::createDirectory($directory, recursive: true);
        } elseif (!FileSystem::isEmptyDirectory($directory)) {
            throw new InvalidArgumentException(sprintf('Page "%s" already exists', $relativePath));
        }

        $this->write($relativePath, $this->filename($template, $language), $frontmatter, $content);
    }

    /**
     * Replace the content of a page in the given language, moving its directory if the path changes
     *
     * The content in the other languages is left as it is
     *
     * @param array<string, mixed> $frontmatter
     * @param string|null          $newRelativePath Path to move the page to, or `null` to leave it where it is
     *
     * @throws InvalidArgumentException If the page does not exist
     */
    public function update(string $relativePath, string $template, ?string $language, array $frontmatter, string $content, ?string $newRelativePath = null): void
    {
        if (!$this->exists($relativePath)) {
            throw new InvalidArgumentException(sprintf('Page "%s" not found', $relativePath));
        }

        $newRelativePath ??= $relativePath;
        $directory = $this->absolutePath($newRelativePath);
        $filename = $this->filename($template, $language);
        $previousFilename = $this->contentFiles($relativePath)[$language ?? '']['filename'] ?? null;

        if ($newRelativePath !== $relativePath) {
            FileSystem::moveDirectory($this->absolutePath($relativePath), $directory, overwrite: FileSystem::isEmptyDirectory($directory, assertExists: false));
        }

        if ($previousFilename !== null && $previousFilename !== $filename) {
            FileSystem::delete($directory . $previousFilename);
        }

        $this->write($newRelativePath, $filename, $frontmatter, $content);
    }

    /**
     * Copy the files of a page to another one, except for the content files
     */
    public function copyFiles(string $from, string $to): void
    {
        foreach (FileSystem::listFiles($this->absolutePath($from)) as $file) {
            if (!str_ends_with($file, $this->extension)) {
                FileSystem::copy($this->absolutePath($from) . $file, $this->absolutePath($to) . $file);
            }
        }
    }

    /**
     * Delete the directory of a page, or only the content file with the given name
     */
    public function delete(string $relativePath, ?string $filename = null): void
    {
        FileSystem::delete($this->absolutePath($relativePath) . $filename, recursive: $filename === null);
        FileSystem::touch($this->path);
    }

    /**
     * Get the absolute path of a directory
     */
    public function absolutePath(string $relativePath): string
    {
        return $this->path . $relativePath;
    }

    /**
     * Get the route of a page from its path
     *
     * @throws RuntimeException If the ordering numbers cannot be removed from the path due to a regex error
     */
    private static function pathToRoute(string $relativePath): string
    {
        $route = preg_replace('~[/\\\](\d+-)~', '/', $relativePath)
            ?? throw new RuntimeException(sprintf('Replacement failed with error: %s', preg_last_error_msg()));

        return Uri::normalize(Str::append($route, '/'));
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
    private function write(string $relativePath, string $filename, array $frontmatter, string $content): void
    {
        $yaml = Yaml::encode($frontmatter);

        // There is no newline after a multiline value at the end
        if ($yaml !== '' && !str_ends_with($yaml, "\n")) {
            $yaml .= "\n";
        }

        // Both the delimiters are needed even if the frontmatter is empty
        $delimiter = '---' . PHP_EOL;

        FileSystem::write($this->absolutePath($relativePath) . $filename, $delimiter . $yaml . $delimiter . $content);
        FileSystem::touch($this->path);
    }

    /**
     * Find the directories of the pages in the given path and their content files
     *
     * @return array<string, list<string>>
     */
    private function scan(string $relativePath = DIRECTORY_SEPARATOR, bool $recursive = true): array
    {
        clearstatcache();

        $pages = [];
        $relativePaths = $this->listPages($relativePath);

        while (($relativePath = array_pop($relativePaths)) !== null) {
            if (($files = $this->listDirectory($relativePath)['files']) !== []) {
                $pages[$relativePath] = $files;
            }

            if ($recursive) {
                array_push($relativePaths, ...$this->listPages($relativePath));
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
    private function listPages(string $relativePath): array
    {
        $relativePaths = [];

        foreach ($this->listDirectory($relativePath)['directories'] as $directory) {
            if (!str_starts_with($directory, '_')) {
                $relativePaths[] = $relativePath . $directory . DIRECTORY_SEPARATOR;
            }
        }

        return $relativePaths;
    }

    /**
     * List the content files and the subdirectories of a directory
     *
     * @return array{files: list<string>, directories: list<string>}
     */
    private function listDirectory(string $relativePath): array
    {
        $list = $this->reader->read($this->absolutePath($relativePath), function (string $directory): array {
            $list = ['files' => [], 'directories' => []];

            foreach (FileSystem::listContents($directory) as $item) {
                if (str_ends_with($item, $this->extension) && FileSystem::isFile($directory . $item, assertExists: false)) {
                    $list['files'][] = $item;
                } elseif (FileSystem::isDirectory($directory . $item, assertExists: false)) {
                    $list['directories'][] = $item;
                }
            }

            return $list;
        });

        // The directory may have been deleted in the meantime
        return $list ?? ['files' => [], 'directories' => []];
    }

    /**
     * Get the content files of a page by language, using an empty string for the one without a language
     *
     * @return array<string, array{language: string|null, filename: string, template: string}>
     */
    private function contentFiles(string $relativePath): array
    {
        $files = [];

        foreach ($this->listDirectory($relativePath)['files'] as $filename) {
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
}
