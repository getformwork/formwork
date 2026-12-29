<?php

namespace Formwork\Tests\Unit\Commands\Fixtures;

use Formwork\Commands\CommandInterface;
use League\CLImate\Exceptions\InvalidArgumentException;

/**
 * Command which does not report by itself the arguments it does not accept
 */
final class RejectingCommandFixture implements CommandInterface
{
    public function __invoke(?array $argv = null): never
    {
        throw new InvalidArgumentException('Invalid argument for the command.');
    }
}
