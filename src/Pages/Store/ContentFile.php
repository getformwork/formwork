<?php

namespace Formwork\Pages;

use Formwork\Files\File;
use Formwork\Parsers\Yaml;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Symfony\Component\Yaml\Exception\ParseException;
use UnexpectedValueException;

class ContentFile extends File
{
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
     * Return whether the content file is empty
     */
    public function isEmpty(): bool
    {
        return $this->frontmatter === [] && $this->content === '';
    }

    /**
     * Get the data from the Yaml frontmatter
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
     * Load data from the content file
     */
    protected function load(): void
    {
        $contents = FileSystem::read($this->path);

        if (!preg_match('/(?:\s|^)-{3}\s*(.+?)\s*-{3}\s*(.*?)\s*$/s', $contents, $matches, PREG_OFFSET_CAPTURE)) {
            throw new UnexpectedValueException("Invalid page format in \"{$this->path}\"");
        }

        [, [$frontmatter, $frontmatterOffset], [$content]] = $matches;

        try {
            $this->frontmatter = Arr::undot(Yaml::parse($frontmatter));
        } catch (ParseException $e) {
            // Report the line of the content file instead of the one of the frontmatter
            if ($e->getParsedLine() > 0) {
                $e->setParsedLine($e->getParsedLine() + substr_count($contents, "\n", 0, $frontmatterOffset));
            }
            $e->setParsedFile($this->path);
            throw $e;
        }

        $this->content = str_replace("\r\n", "\n", $content);
    }
}
