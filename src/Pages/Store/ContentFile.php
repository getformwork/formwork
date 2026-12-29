<?php

namespace Formwork\Pages\Store;

use Formwork\Files\File;
use Formwork\Parsers\Exceptions\ParseException;
use Formwork\Parsers\Yaml;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;

/**
 * Represents the content file of a page, with its frontmatter and content
 */
class ContentFile extends File
{
    /**
     * Delimiter of the frontmatter, at the beginning of a line
     */
    private const string DELIMITER = '---';

    /**
     * Characters removed around the frontmatter and the content
     */
    private const string WHITESPACE = " \t\n\r\v\f";

    /**
     * Data from the Yaml frontmatter
     *
     * @var array<string, mixed>
     */
    protected array $frontmatter;

    /**
     * Content below the frontmatter
     */
    protected string $content;

    public function __construct(string $path)
    {
        parent::__construct($path);

        $this->load();
    }

    /**
     * Check if the content file is empty
     */
    public function isEmpty(): bool
    {
        return $this->frontmatter === [] && $this->content === '';
    }

    /**
     * Get the data from the YAML frontmatter
     *
     * @return array<string, mixed>
     */
    public function frontmatter(): array
    {
        return $this->frontmatter;
    }

    /**
     * Get the content
     */
    public function content(): string
    {
        return $this->content;
    }

    /**
     * Get the contents of a content file with the given data
     *
     * @internal
     *
     * @since 3.0.0
     *
     * @param array<string, mixed> $frontmatter
     */
    public static function format(array $frontmatter, string $content): string
    {
        $delimiter = self::DELIMITER . PHP_EOL;
        $yaml = Yaml::encode($frontmatter);

        // There is no newline after a multiline value at the end
        if ($yaml !== '' && !str_ends_with($yaml, "\n")) {
            $yaml .= "\n";
        }

        // Both the delimiters are needed even if the frontmatter is empty
        return $delimiter . $yaml . $delimiter . $content;
    }

    /**
     * Load the data from the content file
     *
     * Files without a frontmatter have only the content
     *
     * @throws ParseException If the frontmatter is not valid YAML or it is not closed
     */
    protected function load(): void
    {
        $contents = FileSystem::read($this->path);

        [$frontmatter, $frontmatterOffset, $content] = $this->split($contents) ?? ['', 0, $this->withoutFrontmatter($contents)];

        try {
            $this->frontmatter = Arr::undot(Yaml::parse($frontmatter));
        } catch (ParseException $e) {
            $line = $e->parsedLine();

            // Report the line of the content file instead of the one of the frontmatter
            if ($line !== null) {
                // Values left open are reported after the end of the frontmatter
                $line = min($line, substr_count(rtrim($frontmatter), "\n") + 1) + substr_count($contents, "\n", 0, $frontmatterOffset);
            }

            throw $e->withPosition($this->path, $line);
        }

        // Text between two horizontal rules is not a frontmatter
        if ($this->frontmatter !== [] && array_is_list($this->frontmatter)) {
            $this->frontmatter = [];
            $content = trim($contents, self::WHITESPACE);
        }

        $this->content = str_replace("\r\n", "\n", $content);
    }

    /**
     * Get the content of a file without a frontmatter
     *
     * @throws ParseException If the file begins with a delimiter, as the frontmatter could be shown to the visitors
     */
    private function withoutFrontmatter(string $contents): string
    {
        $content = trim($contents, self::WHITESPACE);

        if (str_starts_with($content, self::DELIMITER)) {
            $line = substr_count($contents, "\n", 0, strspn($contents, self::WHITESPACE)) + 1;
            throw new ParseException('The frontmatter is not closed', $line, parsedFile: $this->path);
        }

        return $content;
    }

    /**
     * Split the contents of the file into the frontmatter and the content after it
     *
     * The frontmatter is between the first two `---` delimiters at the beginning of a line
     *
     * @return array{string, int, string}|null Frontmatter with its offset and content, or `null` if there is no frontmatter
     */
    private function split(string $contents): ?array
    {
        $length = strlen(self::DELIMITER);

        if (($start = $this->findDelimiter($contents)) === null) {
            return null;
        }

        $start += $length;

        $end = $this->findDelimiter($contents, $start);
        $end = $this->findAttachedDelimiter($contents, $start, $end ?? strlen($contents)) ?? $end;

        if ($end === null) {
            return null;
        }

        $frontmatter = ltrim(substr($contents, $start, $end - $start), self::WHITESPACE);
        $trimmedFrontmatter = rtrim($frontmatter, self::WHITESPACE);

        return [
            // The newlines at the end can be part of a multiline value
            $trimmedFrontmatter . str_repeat("\n", substr_count($frontmatter, "\n", strlen($trimmedFrontmatter))),
            $start + strspn($contents, self::WHITESPACE, $start),
            trim(substr($contents, $end + $length), self::WHITESPACE),
        ];
    }

    /**
     * Find the first delimiter at the beginning of a line from the given offset
     */
    private function findDelimiter(string $contents, int $offset = 0): ?int
    {
        if ($offset === 0 && str_starts_with($contents, self::DELIMITER)) {
            return 0;
        }

        $position = strpos($contents, "\n" . self::DELIMITER, $offset);

        return $position === false ? null : $position + 1;
    }

    /**
     * Find a delimiter attached to the last line of a multiline value, as they were written before Formwork 3.0
     */
    private function findAttachedDelimiter(string $contents, int $start, int $end): ?int
    {
        $offset = $start;

        while (($position = strpos($contents, self::DELIMITER, $offset)) !== false && $position < $end) {
            $offset = $position + 1;
            $next = $position + strlen(self::DELIMITER);

            // The delimiter must be at the end of a line, after something else
            if (
                strspn($contents, "\r\n", $next, 1) === 0 && $next !== strlen($contents)
                || str_contains(self::WHITESPACE . '-', $contents[$position - 1])
            ) {
                continue;
            }

            $line = (int) strrpos($contents, "\n", $position - strlen($contents)) + 1;

            // The lines of multiline values are always indented
            if ($line > $start && $contents[$line] === ' ') {
                return $position;
            }
        }

        return null;
    }
}
