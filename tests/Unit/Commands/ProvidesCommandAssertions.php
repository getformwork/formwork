<?php

namespace Formwork\Tests\Unit\Commands;

use Formwork\App;
use Formwork\Commands\CommandInterface;
use Formwork\Tests\Unit\Commands\Fixtures\StandardStreamsFixture;
use Formwork\Utils\FileSystem;
use League\CLImate\CLImate;
use League\CLImate\Util\Writer\Buffer;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs commands over the application of the tests, capturing what they print
 *
 * @mixin TestCase
 */
trait ProvidesCommandAssertions
{
    /**
     * Run a command and check its exit code and what it prints (standard output and error together)
     *
     * What is written to the standard streams is captured too, as the commands run by the runner get their own default console.
     *
     * Each expectation is a string that must be printed, a `/regular expression/` that must match, or a string
     * prefixed with `!` that must not be printed.
     *
     * @param class-string<CommandInterface> $command
     * @param list<string>                   $arguments
     * @param list<string>                   $expectations
     */
    protected function assertCommand(string $command, array $arguments, int $exitCode, array $expectations = []): void
    {
        $app = App::instance();
        $app->load();

        $buffer = new Buffer();

        $instance = new $command($app, $this->bufferedConsole($buffer));

        [$code, $captured] = StandardStreamsFixture::capture(static fn(): int => $instance(['bin/formwork test', ...$arguments]));

        $this->assertOutput($buffer->get() . $captured, $code, $exitCode, $expectations);
    }

    /**
     * Create a console writing standard output and error, without colors, to the given buffer
     */
    protected function bufferedConsole(Buffer $buffer, CLImate $climate = new CLImate()): CLImate
    {
        $climate->output->add('out', $buffer)->defaultTo('out');
        $climate->output->add('error', $buffer);
        $climate->forceAnsiOff();

        return $climate;
    }

    /**
     * Run `bin/formwork` over the installation of the tests, in a separate process as it terminates the script and
     * runs the commands with their own console
     *
     * @param list<string> $arguments
     * @param list<string> $expectations
     */
    protected function assertBinary(array $arguments, int $exitCode, array $expectations = []): void
    {
        $vendorPath = $this->createVendor(App::instance()->rootPath());

        $process = new Process([new PhpExecutableFinder()->find() ?: 'php', $vendorPath . '/bin/formwork', ...$arguments]);
        $process->setTimeout(60);
        $process->run();

        $this->assertOutput($process->getOutput() . $process->getErrorOutput(), $process->getExitCode(), $exitCode, $expectations);
    }

    #[After]
    protected function removeCommandFiles(): void
    {
        $vendorPath = App::instance()->rootPath() . '/vendor';

        if (FileSystem::exists($vendorPath)) {
            FileSystem::delete($vendorPath, recursive: true);
        }
    }

    /**
     * Create the files written by Composer when Formwork is installed in the `vendor` directory of a site
     */
    private function createVendor(string $rootPath): string
    {
        $vendorPath = $rootPath . '/vendor';
        $systemPath = App::instance()->systemPath();

        FileSystem::createDirectory($vendorPath . '/bin', recursive: true);
        FileSystem::createDirectory($vendorPath . '/composer');

        FileSystem::write($vendorPath . '/composer/installed.php', <<<'PHP'
            <?php return ['root' => ['name' => 'example/site', 'install_path' => __DIR__ . '/../../'], 'versions' => []];
            PHP);

        FileSystem::write($vendorPath . '/autoload.php', <<<PHP
            <?php
            require '{$systemPath}/vendor/autoload.php';
            (new Composer\\Autoload\\ClassLoader(__DIR__))->register(true);
            PHP);

        FileSystem::write($vendorPath . '/bin/formwork', <<<PHP
            <?php
            \$GLOBALS['_composer_autoload_path'] = __DIR__ . '/../autoload.php';
            include '{$systemPath}/bin/formwork';
            PHP);

        return $vendorPath;
    }

    /**
     * @param list<string> $expectations
     */
    private function assertOutput(string $output, ?int $code, int $exitCode, array $expectations): void
    {
        // Consoles add colors when they write to a terminal
        $output = (string) preg_replace('/\e\[[\d;]*m/', '', $output);

        $this->assertSame($exitCode, $code, $output);

        foreach ($expectations as $expectation) {
            match (true) {
                str_starts_with($expectation, '!') => $this->assertStringNotContainsString(substr($expectation, 1), $output),
                str_starts_with($expectation, '/') => $this->assertMatchesRegularExpression($expectation, $output),
                default                            => $this->assertStringContainsString($expectation, $output),
            };
        }
    }
}
