<?php

namespace Formwork\Tests\Unit\Users;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Session\Session;
use Formwork\Parsers\Yaml;
use Formwork\Tests\BuildsTranslations;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use Formwork\Users\Permissions;
use Formwork\Users\Role;
use Formwork\Users\RoleCollection;
use Formwork\Users\User;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use Psr\Log\LoggerInterface;

/**
 * @mixin TestCase
 */
trait BuildsUsers
{
    use BuildsTranslations;

    protected string $accountsPath;

    protected string $imagesPath;

    protected function setUpUsers(): void
    {
        $this->accountsPath = FileSystem::joinPaths(TESTS_TMP_PATH, 'users', 'sandbox', 'accounts');
        $this->imagesPath = FileSystem::joinPaths(TESTS_TMP_PATH, 'users', 'sandbox', 'images');
        FileSystem::createDirectory($this->accountsPath, recursive: true);
        FileSystem::createDirectory($this->imagesPath, recursive: true);

        $config = clone App::instance()->config();
        $config->set('system.users.paths.accounts', $this->accountsPath);
        $config->set('system.users.paths.images', $this->imagesPath);

        TestApplication::replaceService(Config::class, $config);
        TestApplication::replaceService(RoleCollection::class, $this->roles());
    }

    protected function roles(): RoleCollection
    {
        $translations = $this->translationsWith([]);

        return new RoleCollection([
            'admin'  => new Role('admin', 'Administrator', new Permissions(['panel' => true]), $translations),
            'editor' => new Role('editor', 'Editor', new Permissions(['panel' => true, 'panel.users' => false, 'panel.config' => false]), $translations),
            'user'   => new Role('user', 'User', new Permissions(['panel' => false]), $translations),
        ]);
    }

    /**
     * Get the users with the accounts in the sandbox
     */
    protected function users(?Session $session = null, ?EventDispatcher $eventDispatcher = null, ?RoleCollection $roleCollection = null, ?LoggerInterface $logger = null): Users
    {
        return new Users(
            'users',
            App::instance()->config(),
            $roleCollection ?? App::instance()->getService(RoleCollection::class),
            App::instance()->schemes(),
            $session ?? new InMemorySessionFixture(),
            $eventDispatcher ?? new EventDispatcher(),
            $logger,
        );
    }

    /**
     * Create a user as if its account had been read
     *
     * @param array<string, mixed> $data
     */
    protected function makeUser(array $data): User
    {
        return new User(account: $data);
    }

    /**
     * Write the account of a user
     *
     * @param array<string, mixed> $data
     */
    protected function writeAccount(array $data): void
    {
        Yaml::encodeToFile($data, FileSystem::joinPaths($this->accountsPath, "{$data['username']}.yaml"));
    }

    /**
     * Read the account of a user
     *
     * @return array<string, mixed>
     */
    protected function readAccount(string $username): array
    {
        return Yaml::parseFile(FileSystem::joinPaths($this->accountsPath, "{$username}.yaml"));
    }

    protected function createImage(string $name, ?string $directory = null): void
    {
        $image = imagecreatetruecolor(4, 4);
        imagepng($image, ($directory ?? $this->imagesPath) . '/' . $name);
    }
}
