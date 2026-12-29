<?php

namespace Formwork\Commands;

use Formwork\App;
use Formwork\Services\Container;
use League\CLImate\CLImate;
use League\CLImate\Exceptions\InvalidArgumentException;

/**
 * Runs the commands of `vendor/bin/formwork` and shows their list
 *
 * @since 2.1.0
 */
final readonly class FormworkCommandRunner implements CommandInterface
{
    public function __construct(
        private App $app,
        private CLImate $climate = new CLImate(),
    ) {
        $this->climate->description(sprintf('<bold>Formwork <cyan>%s</cyan></bold> CLI', App::VERSION));

        $this->climate->arguments->add([
            'command' => [
                'description' => 'Command to run',
                'required'    => true,
            ],
            'arguments' => [
                'description' => 'Arguments to pass to the command',
            ],
            'help' => [
                'prefix'      => 'h',
                'longPrefix'  => 'help',
                'description' => 'Show this help screen',
                'noValue'     => true,
            ],
            'version' => [
                'prefix'      => 'v',
                'longPrefix'  => 'version',
                'description' => 'Show Formwork version',
                'noValue'     => true,
            ],
        ]);
    }

    public function __invoke(?array $argv = null): int
    {
        $argv ??= $_SERVER['argv'] ?? [];

        if ($this->hasDirectArgument('version', $argv)) {
            $this->climate->out(sprintf('<bold>Formwork <cyan>%s</cyan></bold>', App::VERSION));
            return 0;
        }

        // Commands are added by the service providers and the plugins
        $this->app->load();

        if (count($argv) < 2 || $this->hasDirectArgument('help', $argv)) {
            $this->help($argv);
            return 0;
        }

        try {
            $this->climate->arguments->parse($argv);
        } catch (InvalidArgumentException $e) {
            $this->climate->error($e->getMessage());
            return 1;
        }

        $command = (string) $this->climate->arguments->get('command');

        if ($this->app->commands()->has($command)) {
            try {
                $instance = $this->app->getService(Container::class)->build($this->app->commands()->get($command));

                /** @var list<string> */
                $arguments = [sprintf('%s %s', $argv[0], $command), ...array_slice($argv, 2)];

                return $instance($arguments);
            } catch (InvalidArgumentException $e) {
                $this->climate->error($e->getMessage());
                return 1;
            }
        }

        $this->climate->error(sprintf('Invalid command: %s.', $command));
        return 1;
    }

    /**
     * @param list<string> $argv
     */
    public function help(array $argv): void
    {
        $this->climate->usage($argv);
        $this->climate->br();
        $this->climate->out('Available Commands:');

        foreach ($this->app->commands()->descriptions() as $name => $description) {
            $this->climate->tab()->out($name);

            if ($description !== '') {
                $this->climate->tab(2)->out($description);
            }
        }
    }

    /**
     * @param list<string> $argv
     */
    private function hasDirectArgument(string $name, array $argv): bool
    {
        return count($argv) === 2 && $this->climate->arguments->defined($name, $argv);
    }
}
