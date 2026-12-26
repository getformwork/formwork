<?php

namespace Formwork\Commands;

use InvalidArgumentException;

/**
 * Holds the commands available to `vendor/bin/formwork`
 *
 * @since 3.0.0
 */
final class Commands
{
    /**
     * @var array<string, array{description: string, command: class-string<CommandInterface>}>
     */
    private array $commands = [];

    /**
     * Add a command, replacing the one with the same name
     *
     * @param class-string<CommandInterface> $class
     *
     * @throws InvalidArgumentException If the class does not implement `CommandInterface`
     */
    public function add(string $name, string $class, string $description = ''): void
    {
        if (!is_subclass_of($class, CommandInterface::class)) {
            throw new InvalidArgumentException(sprintf('Invalid class "%s" for command "%s": it must implement "%s"', $class, $name, CommandInterface::class));
        }

        $this->commands[$name] = ['description' => $description, 'command' => $class];
    }

    /**
     * Return whether a command is available
     */
    public function has(string $name): bool
    {
        return isset($this->commands[$name]);
    }

    /**
     * Get the class of a command
     *
     * @throws InvalidArgumentException If the command is not available
     *
     * @return class-string<CommandInterface>
     */
    public function get(string $name): string
    {
        return $this->commands[$name]['command'] ?? throw new InvalidArgumentException(sprintf('Invalid command "%s"', $name));
    }

    /**
     * Get the descriptions of the commands, sorted by name
     *
     * @return array<string, string>
     */
    public function descriptions(): array
    {
        $descriptions = array_map(static fn(array $command): string => $command['description'], $this->commands);
        ksort($descriptions);
        return $descriptions;
    }
}
