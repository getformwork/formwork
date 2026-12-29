<?php

namespace Formwork\Tests\Unit\Users;

use Closure;
use Formwork\App;
use Formwork\Config\Config;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Files\FileFactory;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Http\Session\Session;
use Formwork\Router\Events\RouteActionResolvedEvent;
use Formwork\Router\Route;
use Formwork\Router\RouteParams;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Tests\BuildsTranslations;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use Formwork\Tests\Unit\Users\Fixtures\PermissionActionsFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translations;
use Formwork\Users\Attributes\Permission;
use Formwork\Users\Permissions;
use Formwork\Users\User;
use Formwork\Users\Users;
use Formwork\Users\UsersServiceProvider;
use Formwork\Utils\FileSystem;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(UsersServiceProvider::class)]
#[CoversClass(Permission::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class UsersServiceTest extends TestCase
{
    use BuildsTranslations;

    private string $rolesPath;

    private string $accountsPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rolesPath = TESTS_TMP_PATH . '/users/roles';
        $this->accountsPath = TESTS_TMP_PATH . '/users/accounts';
        FileSystem::createDirectory($this->rolesPath, recursive: true);
        FileSystem::createDirectory($this->accountsPath, recursive: true);
    }

    public function testRolesAreLoadedWithTheirPermissions(): void
    {
        FileSystem::write($this->rolesPath . '/admin.yaml', "title: Administrator\npermissions:\n  panel: true\n  panel.users: true\n");
        FileSystem::write($this->rolesPath . '/editor.yaml', "title: Editor\npermissions:\n  panel: true\n  panel.users: false\n");

        $users = $this->resolve();

        $this->assertEqualsCanonicalizing(['admin', 'editor'], $users->roles()->keys());
        $this->assertTrue($users->roles()->get('admin')?->permissions()->has('panel.users'));
        $this->assertSame('Editor', $users->roles()->get('editor')?->title());
    }

    public function testRolesWithoutPermissionsHaveNone(): void
    {
        FileSystem::write($this->rolesPath . '/guest.yaml', "title: Guest\n");

        $role = $this->resolve()->roles()->get('guest');

        $this->assertFalse($role?->permissions()->has('panel'));
    }

    public function testAccountsAreLoadedByUsername(): void
    {
        $this->writeAccount('user', 'user');
        $this->writeAccount('another-user', 'another-user');

        $users = $this->resolve();

        $this->assertSame(['another-user', 'user'], $users->all()->keys());
        $this->assertSame('user@example.test', $users->find('user')?->email());
    }

    public function testTheUsernameIsTheNameOfTheAccountFile(): void
    {
        $this->writeAccount('renamed', 'original');

        $users = $this->resolve();

        $this->assertNull($users->find('original'));
        $this->assertSame('renamed', $users->find('renamed')?->username());
    }

    public function testThereAreNoUsersWithoutAccounts(): void
    {
        $users = $this->resolve();

        $this->assertSame(0, $users->count());
        $this->assertTrue($users->all()->isEmpty());
    }

    public function testNonYamlFilesInTheAccountsDirectoryAreIgnored(): void
    {
        $this->writeAccount('user', 'user');
        FileSystem::write($this->accountsPath . '/.gitkeep', '');
        FileSystem::write($this->accountsPath . '/notes.txt', 'not an account');

        $this->assertSame(['user'], $this->resolve()->all()->keys());
    }

    public function testNonYamlFilesInTheRolesDirectoryAreIgnored(): void
    {
        FileSystem::write($this->rolesPath . '/admin.yaml', "title: Administrator\n");
        FileSystem::write($this->rolesPath . '/README.md', '# Roles');

        $this->assertSame(['admin'], array_keys($this->resolve()->roles()->toArray()));
    }

    public function testUsersAreResolvedOnlyOnce(): void
    {
        $container = $this->container();

        $this->assertSame($container->get(Users::class), $container->get(Users::class));
    }

    public function testActionsArePreservedWhenTheUserHasTheirPermission(): void
    {
        $restricted = new PermissionActionsFixture()->restricted(...);

        $this->assertSame($restricted, $this->authorize($restricted, $this->userWith(['panel.test' => true])));
    }

    /**
     * @param array<string, bool> $permissions
     */
    #[DataProvider('missingPermissionsProvider')]
    public function testActionsAreForbiddenWhenTheUserLacksTheirPermission(array $permissions): void
    {
        $restricted = new PermissionActionsFixture()->restricted(...);

        $this->assertSame(ResponseStatus::Forbidden, $this->authorize($restricted, $this->userWith($permissions))()->status());
    }

    /**
     * @return iterable<string, array{array<string, bool>}>
     */
    public static function missingPermissionsProvider(): iterable
    {
        yield 'without permissions' => [[]];
        yield 'with the permission denied' => [['panel.test' => false]];
        yield 'with another permission' => [['panel.other' => true]];
    }

    public function testActionsAreForbiddenWhenNobodyIsLoggedIn(): void
    {
        $restricted = new PermissionActionsFixture()->restricted(...);

        $this->assertSame(ResponseStatus::Forbidden, $this->authorize($restricted, null)()->status());
    }

    public function testClosuresCanRequirePermissionsToo(): void
    {
        $restricted = #[Permission('panel.test')] static fn(): string => 'restricted';

        $this->assertSame($restricted, $this->authorize($restricted, $this->userWith(['panel.test' => true])));
        $this->assertSame(ResponseStatus::Forbidden, $this->authorize($restricted, null)()->status());
    }

    public function testPermissionsCanDependOnTheParametersOfTheRoute(): void
    {
        $restricted = new PermissionActionsFixture()->restrictedByRoute(...);
        $user = $this->userWith(['panel.content.events' => true]);

        $this->assertSame($restricted, $this->authorize($restricted, $user, new RouteParams(['type' => 'events'])));
        $this->assertSame(ResponseStatus::Forbidden, $this->authorize($restricted, $user, new RouteParams(['type' => 'notes']))()->status());
    }

    public function testActionsWithoutAPermissionAreNeverReplacedNorLoadUsers(): void
    {
        $open = new PermissionActionsFixture()->open(...);

        $this->assertSame($open, $this->authorize($open, null, usersAreAvailable: false));
    }

    private function writeAccount(string $file, string $username): void
    {
        FileSystem::write($this->accountsPath . "/{$file}.yaml", "username: {$username}\nfullname: " . ucfirst($username) . "\nhash: '\$2y\$10\$abcdefghijklmnopqrstuuOe0oSWJEQ0VPYrTzm/BCUzLYRlCwV7a'\nemail: {$username}@example.test\nlanguage: en\n");
    }

    /**
     * @param array<string, bool> $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = $this->createStub(User::class);
        $user->method('permissions')->willReturn(new Permissions($permissions));

        return $user;
    }

    /**
     * Resolve the action of a route with the listener added to the event dispatcher
     */
    private function authorize(Closure $action, ?User $user, ?RouteParams $routeParams = null, bool $usersAreAvailable = true): Closure
    {
        $users = $this->createStub(Users::class);
        $users->method('current')->willReturn($user);

        $errors = $this->createStub(ErrorsControllerInterface::class);
        $errors->method('error')->willReturnCallback(static fn(ResponseStatus $responseStatus): Response => new Response('Error', $responseStatus));

        $container = new Container();
        new UsersServiceProvider()->register($container);
        $container->define(Container::class, $container);
        $container->define(EventDispatcher::class);
        $container->define(Users::class, $usersAreAvailable ? $users : static fn() => throw new LogicException('Users must not be resolved'));
        $container->define(ErrorsControllerInterface::class, $errors);
        $container->define(RouteParams::class, $routeParams ?? new RouteParams([]));

        return $container->get(EventDispatcher::class)->dispatch(new RouteActionResolvedEvent(new Route('test', '/test/'), $action))->action();
    }

    private function resolve(): Users
    {
        return $this->container()->get(Users::class);
    }

    private function container(): Container
    {
        $config = new Config(['system' => [
            'users' => ['paths' => ['roles' => $this->rolesPath, 'accounts' => $this->accountsPath, 'images' => TESTS_TMP_PATH . '/users/images']],
        ]], resolved: true);

        $container = new Container();
        new UsersServiceProvider()->register($container);
        $container->define(Container::class, $container);
        $container->define(EventDispatcher::class);
        $container->define(Config::class, $config);
        $container->define(Session::class, new InMemorySessionFixture());
        $container->define(Schemes::class, App::instance()->schemes());
        $container->define(Translations::class, $this->translationsWith([]));
        $container->define(FileFactory::class, App::instance()->getService(FileFactory::class));

        return $container;
    }
}
