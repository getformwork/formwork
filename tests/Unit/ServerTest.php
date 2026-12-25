<?php

namespace Formwork\Tests\Unit;

use Formwork\Parsers\Json;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Checks which files are served by the router script of the development server, without passing through Formwork
 */
#[CoversNothing]
#[UsesTempDirectory]
final class ServerTest extends TestCase
{
    /**
     * Files of a site and whether they are public
     */
    private const array FILES = [
        '/robots.txt'                          => true,
        '/favicon.ico'                         => true,
        '/sitemap.xml'                         => true,
        '/apple-touch-icon.png'                => true,
        '/assets/images/0a1b/image.jpg'        => true,
        '/.well-known/security.txt'            => true,
        '/.well-known/apple-app-site-link'     => true,
        '/index.php'                           => false,
        '/composer.json'                       => false,
        '/composer.lock'                       => false,
        '/README.md'                           => false,
        '/LICENSE'                             => false,
        '/.env'                                => false,
        '/.htaccess'                           => false,
        '/.hidden.txt'                         => false,
        '/assets/shell.php'                    => false,
        '/assets/shell.PHP'                    => false,
        '/assets/shell.phtml'                  => false,
        '/.well-known/shell.php'               => false,
        '/backup/site.zip'                     => false,
        '/cache/page.html'                     => false,
        '/logs/formwork.txt'                   => false,
        '/site/config/system.yaml'             => false,
        '/site/pages/index/image.png'          => false,
        '/site/assets/image.png'               => false,
        '/vendor/getformwork/formwork/app.svg' => false,
    ];

    public function testOnlyPublicFilesAreServedDirectly(): void
    {
        foreach (array_keys(self::FILES) as $file) {
            if (!FileSystem::isDirectory($directory = dirname(TESTS_TMP_PATH . $file), assertExists: false)) {
                FileSystem::createDirectory($directory, recursive: true);
            }
            FileSystem::write(TESTS_TMP_PATH . $file, '');
        }

        $this->assertSame(self::FILES, $this->servedDirectly(array_keys(self::FILES)));
    }

    public function testMissingFilesAndDirectoriesAreHandledByFormwork(): void
    {
        FileSystem::createDirectory(TESTS_TMP_PATH . '/assets/images', recursive: true);
        FileSystem::write(TESTS_TMP_PATH . '/index.php', '');

        $this->assertSame(
            ['/' => false, '/about/' => false, '/robots.txt' => false, '/assets/images' => false],
            $this->servedDirectly(['/', '/about/', '/robots.txt', '/assets/images']),
        );
    }

    /**
     * Run the script for each path in a separate process, as it logs the requests on shutdown
     *
     * @param list<string> $paths
     *
     * @return array<string, bool>
     */
    private function servedDirectly(array $paths): array
    {
        $script = <<<'PHP'
            [, $server, $root, $paths] = $argv;
            $result = [];
            foreach (json_decode($paths) as $path) {
                $_SERVER = ['DOCUMENT_ROOT' => $root, 'SCRIPT_NAME' => $path, 'REQUEST_URI' => $path, 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1', 'REMOTE_PORT' => 80];
                $result[$path] = (require $server) === false;
            }
            echo json_encode($result);
            PHP;

        $process = new Process([
            new PhpExecutableFinder()->find() ?: 'php', '-r', $script, '--',
            TestInstallation::systemPath() . '/server.php', TESTS_TMP_PATH, Json::encode($paths),
        ]);

        return Json::parse($process->mustRun()->getOutput());
    }
}
