<?php

namespace Formwork\Tests\Unit\Users;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Events\EventDispatcher;
use Formwork\Files\FileFactory;
use Formwork\Http\Session\Session;
use Formwork\Parsers\Yaml;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use Formwork\Translations\Translations;
use Formwork\Users\Permissions;
use Formwork\Users\Role;
use Formwork\Users\RoleCollection;
use Formwork\Users\User;
use Formwork\Users\UserFactory;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;

/**
 * @mixin TestCase
 */
trait BuildsUsers
{
    protected string $accountsPath;

    protected string $imagesPath;

    protected function setUpUsers(): void
    {
        $this->accountsPath = FileSystem::joinPaths(TESTS_TMP_PATH, 'users', 'sandbox', 'accounts');
        $this->imagesPath = FileSystem::joinPaths(TESTS_TMP_PATH, 'users', 'sandbox', 'images');
        FileSystem::createDirectory($this->accountsPath, recursive: true);
        FileSystem::createDirectory($this->imagesPath, recursive: true);
    }

    protected function roles(): RoleCollection
    {
        $translations = new Translations(new Config(['system' => ['translations' => ['fallback' => 'en']]], resolved: true));

        return new RoleCollection([
            'admin'  => new Role('admin', 'Administrator', new Permissions(['panel' => true]), $translations),
            'editor' => new Role('editor', 'Editor', new Permissions(['panel' => true, 'panel.users' => false, 'panel.options' => false]), $translations),
            'user'   => new Role('user', 'User', new Permissions(['panel' => false]), $translations),
        ]);
    }

    /**
     * Get the users with the accounts in the sandbox
     */
    protected function users(?Session $session = null, ?EventDispatcher $eventDispatcher = null, ?RoleCollection $roleCollection = null): Users
    {
        $roleCollection ??= $this->roles();

        return new Users(
            'users',
            $this->usersConfig(),
            $roleCollection,
            App::instance()->schemes(),
            $this->userFactory($roleCollection),
            $session ?? new InMemorySessionFixture(),
            $eventDispatcher ?? new EventDispatcher(),
        );
    }

    protected function userFactory(?RoleCollection $roleCollection = null): UserFactory
    {
        $container = new Container();
        $container->define(Config::class, $this->usersConfig());
        $container->define(RoleCollection::class, $roleCollection ?? $this->roles());
        $container->define(FileFactory::class, App::instance()->getService(FileFactory::class));

        return new UserFactory($container);
    }

    /**
     * Create a user without an account
     *
     * @param array<string, mixed> $data
     */
    protected function makeUser(array $data): User
    {
        return $this->userFactory()->make($data);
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

    private function usersConfig(): Config
    {
        return new Config(['system' => ['users' => ['paths' => ['accounts' => $this->accountsPath, 'images' => $this->imagesPath]]]], resolved: true);
    }
}
