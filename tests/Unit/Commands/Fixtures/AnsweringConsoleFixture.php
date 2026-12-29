<?php

namespace Formwork\Tests\Unit\Commands\Fixtures;

use League\CLImate\CLImate;
use League\CLImate\TerminalObject\Dynamic\Input;
use League\CLImate\Util\Reader\ReaderInterface;
use LogicException;

/**
 * Console which answers to the questions with the given lines instead of reading them from the standard input
 */
final class AnsweringConsoleFixture extends CLImate implements ReaderInterface
{
    /**
     * @param list<string> $answers
     */
    public function __construct(
        private array $answers,
    ) {
        parent::__construct();
    }

    public function input(string $prompt): Input
    {
        /** @var Input */
        return $this->__call('input', [$prompt, $this]);
    }

    public function line(): string
    {
        return array_shift($this->answers) ?? throw new LogicException('There are no more answers');
    }

    public function multiLine(): string
    {
        return $this->line();
    }
}
