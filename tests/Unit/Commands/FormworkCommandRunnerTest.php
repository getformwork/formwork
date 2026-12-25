<?php

namespace Formwork\Tests\Unit\Commands;

use Formwork\App;
use Formwork\Commands\FormworkCommandRunner;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(FormworkCommandRunner::class)]
#[UsesApplication]
final class FormworkCommandRunnerTest extends TestCase
{
    use ProvidesCommandAssertions;

    /**
     * @param list<string> $arguments
     * @param list<string> $expectations
     */
    #[DataProvider('commandResultProvider')]
    public function testCommandExitsWithTheExpectedResult(array $arguments, int $exitCode, array $expectations): void
    {
        $this->assertCommand(FormworkCommandRunner::class, $arguments, $exitCode, $expectations);
    }

    /**
     * @return iterable<string, array{list<string>, int, list<string>}>
     */
    public static function commandResultProvider(): iterable
    {
        $commands = ['Available Commands:', 'backup', 'cache', 'serve', 'updates'];

        yield 'help without arguments' => [[], 0, $commands];
        yield 'help option' => [['--help'], 0, $commands];
        yield 'short help option' => [['-h'], 0, $commands];
        yield 'version option' => [['--version'], 0, [App::VERSION, '!Available Commands:']];
        yield 'short version option' => [['-v'], 0, [App::VERSION, '!Available Commands:']];
        yield 'unknown command' => [['unknown'], 1, ['Invalid command: unknown.']];
        yield 'missing command' => [['--'], 1, ['The following arguments are required: [command].']];
        yield 'command arguments are passed to the command' => [['cache', 'bogus'], 1, ['Invalid action: bogus.']];
        yield 'command options are not rejected' => [['backup', 'list', '--hostname=example.test'], 0, ['No backups found.']];
        yield 'help of a command' => [['backup', '--help'], 0, ['Available Actions:', 'make', '!Available Commands:']];
        yield 'usage of a command shows its name' => [['cache', '--help'], 0, ['bin/formwork test cache', 'Available Actions:']];
        yield 'missing arguments of a command' => [['backup', '--'], 1, ['The following arguments are required: [action].']];
    }

    public function testBinaryRunsTheCommands(): void
    {
        $this->assertBinary(['cache', 'bogus'], 1, ['Invalid action: bogus.']);
    }

    public function testBinaryRunsOverTheSiteFormworkIsInstalledIn(): void
    {
        $rootPath = App::instance()->rootPath();
        FileSystem::createDirectory($rootPath . '/backup');
        FileSystem::write($rootPath . '/backup/of-the-site.zip', '');

        $this->assertBinary(['backup', 'list'], 0, ['of-the-site.zip']);
    }
}
