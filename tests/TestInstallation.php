<?php

namespace Formwork\Tests;

use Formwork\Utils\FileSystem;

final class TestInstallation
{
    /**
     * Path of the site copied into the temporary installations
     */
    private const string SITE_PATH = __DIR__ . '/Fixtures/site';

    /**
     * Directories of the site that are expected to exist, even if there is nothing to copy into them
     */
    private const array EMPTY_DIRECTORIES = ['config/plugins', 'files', 'plugins', 'sessions', 'users/accounts', 'users/images'];

    /**
     * Path of Formwork, the system path of the temporary installations
     */
    public static function systemPath(): string
    {
        return dirname(__DIR__);
    }

    /**
     * Create a temporary installation, removed when the process ends, and return its root path
     */
    public static function create(): string
    {
        $root = sys_get_temp_dir() . '/formwork-tests-' . getmypid() . '-' . bin2hex(random_bytes(4));

        FileSystem::copyDirectory(self::SITE_PATH, $root . '/site');

        foreach (self::EMPTY_DIRECTORIES as $directory) {
            FileSystem::createDirectory($root . '/site/' . $directory, recursive: true);
        }

        register_shutdown_function(static function () use ($root): void {
            if (FileSystem::isDirectory($root, assertExists: false)) {
                FileSystem::deleteDirectory($root, recursive: true);
            }
        });

        return $root;
    }
}
