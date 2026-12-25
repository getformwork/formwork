<?php

namespace Formwork\Tests\Unit\Commands;

use Formwork\Commands\BackupCommand;
use Formwork\Commands\CacheCommand;
use Formwork\Commands\Commands;
use Formwork\Tests\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

#[CoversClass(Commands::class)]
final class CommandsTest extends TestCase
{
    public function testAddedCommandsAreAvailable(): void
    {
        $commands = new Commands();
        $commands->add('foo', CacheCommand::class, 'Foo command');
        $commands->add('bar', BackupCommand::class);

        $this->assertTrue($commands->has('foo'));
        $this->assertFalse($commands->has('baz'));
        $this->assertSame(CacheCommand::class, $commands->get('foo'));
        $this->assertSame(['bar' => '', 'foo' => 'Foo command'], $commands->descriptions());
    }

    public function testCommandsWithTheSameNameAreReplaced(): void
    {
        $commands = new Commands();
        $commands->add('foo', CacheCommand::class, 'Foo command');
        $commands->add('foo', BackupCommand::class, 'New command');

        $this->assertSame(BackupCommand::class, $commands->get('foo'));
        $this->assertSame(['foo' => 'New command'], $commands->descriptions());
    }

    public function testUnknownCommandsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid command "foo"');

        new Commands()->get('foo');
    }

    public function testClassesWhichAreNotCommandsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid class "stdClass" for command "foo"');

        new Commands()->add('foo', $this->unchecked(stdClass::class));
    }
}
