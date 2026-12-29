<?php

namespace Formwork\Tests\Unit\Users;

use Formwork\App;
use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Events\EventDispatcher;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\Events\UserAfterDeleteEvent;
use Formwork\Users\Events\UserAfterSaveEvent;
use Formwork\Users\Events\UserBeforeDeleteEvent;
use Formwork\Users\Events\UserBeforeSaveEvent;
use Formwork\Users\Exceptions\EmailAlreadyUsedException;
use Formwork\Users\Exceptions\UsernameAlreadyUsedException;
use Formwork\Users\RoleCollection;
use Formwork\Users\User;
use Formwork\Users\UserCollection;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use Throwable;

#[CoversClass(Users::class)]
#[CoversClass(UserCollection::class)]
#[CoversClass(RoleCollection::class)]
#[CoversClass(UserAfterDeleteEvent::class)]
#[CoversClass(UserAfterSaveEvent::class)]
#[CoversClass(UserBeforeDeleteEvent::class)]
#[CoversClass(UserBeforeSaveEvent::class)]
#[CoversClass(EmailAlreadyUsedException::class)]
#[CoversClass(UsernameAlreadyUsedException::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class UsersTest extends TestCase
{
    use BuildsUsers;
    use BuildsPasswordHashes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsers();
    }

    public function testRolesAreExposed(): void
    {
        $roles = $this->roles();

        $this->assertSame($roles, $this->users(roleCollection: $roles)->roles());
        $this->assertSame(['admin' => 'Administrator', 'editor' => 'Editor', 'user' => 'User'], $this->users()->availableRoles());
    }

    public function testUsersAreFoundByUsername(): void
    {
        $this->writeAccount(['username' => 'user', 'fullname' => 'Test User']);
        $users = $this->users();

        $this->assertSame('Test User', $users->find('user')?->fullname());
        $this->assertNull($users->find('User'));
        $this->assertNull($users->find('another-user'));
        $this->assertNull($users->find('../accounts/user'));
    }

    public function testAllTheUsersAreIterated(): void
    {
        $this->writeAccount(['username' => 'user']);
        $this->writeAccount(['username' => 'another-user']);
        $users = $this->users();

        $this->assertSame(['another-user' => $users->find('another-user'), 'user' => $users->find('user')], iterator_to_array($users));
    }

    public function testUsersWithInvalidAccountsAreSkipped(): void
    {
        $this->writeAccount(['username' => 'user', 'email' => 'user@example.test']);
        FileSystem::write("{$this->accountsPath}/invalid.yaml", "fullname: 'Test User\n");

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $users = $this->users(logger: $logger);

        $this->assertSame('user', $users->findByEmail('user@example.test')?->username());
        $this->assertSame(['user'], $users->all()->keys());
        $this->assertSame(['user'], $users->query()->ids()->toArray());
        $this->assertSame(["{$this->accountsPath}/invalid.yaml"], array_keys($users->errors()));

        $this->expectException(InvalidContentException::class);
        $users->find('invalid');
    }

    public function testUsersAreAlwaysTheSameInstance(): void
    {
        $this->writeAccount(['username' => 'user', 'email' => 'user@example.test']);
        $users = $this->users();

        $user = $users->find('user');

        $this->assertSame($user, $users->find('user'));
        $this->assertSame($user, $users->all()->get('user'));
        $this->assertSame($user, $users->where('email', 'user@example.test')->first());
    }

    public function testAllTheUsersAreKeyedAndSortedByUsername(): void
    {
        $this->writeAccount(['username' => 'user']);
        $this->writeAccount(['username' => 'another-user']);
        $users = $this->users();

        $this->assertSame(['another-user', 'user'], $users->all()->keys());
        $this->assertSame(2, $users->count());
    }

    public function testUsersCanBeQueried(): void
    {
        $this->writeAccount(['username' => 'user', 'role' => 'admin', 'lastAccess' => 10]);
        $this->writeAccount(['username' => 'another-user', 'role' => 'editor', 'lastAccess' => 30]);
        $this->writeAccount(['username' => 'third-user', 'role' => 'admin', 'lastAccess' => 20]);
        $users = $this->users();

        $this->assertSame(['third-user', 'user'], $users->where('role', 'admin')->get()->keys());
        $this->assertSame(['another-user', 'third-user', 'user'], $users->query()->sortBy('lastAccess', SORT_DESC)->get()->keys());
        $this->assertCount(1, $users->where('lastAccess', '>', 20));
        $this->assertNull($users->where('email', 'missing@example.test')->first());
    }

    public function testQueriesUseTheDefaultValues(): void
    {
        $this->writeAccount(['username' => 'user']);

        $this->assertSame(['user'], $this->users()->where('role', 'user')->where('colorScheme', 'auto')->get()->keys());
    }

    public function testPasswordHashesCannotBeReachedByQueries(): void
    {
        $hash = self::hashPassword('secret-password');
        $this->writeAccount(['username' => 'user', 'hash' => $hash]);
        $users = $this->users();

        $this->assertCount(0, $users->where('hash', $hash));
        $this->assertSame([['username' => 'user', 'hash' => null]], array_values($users->query()->select('username', 'hash')->toArray()));
        $this->assertStringNotContainsString($hash, serialize(iterator_to_array(new ReflectionMethod($users, 'read')->invoke($users))));

        // The user still has it
        $this->assertTrue($users->find('user')?->verifyPassword('secret-password'));
    }

    public function testNobodyIsLoggedInWithoutASession(): void
    {
        $this->writeAccount(['username' => 'user']);
        $session = new InMemorySessionFixture();

        $this->assertNull($this->users($session)->current());

        $session->set(Users::SESSION_LOGGED_USER_KEY, 'user');
        $session->previous = false;

        $this->assertNull($this->users($session)->current());
    }

    public function testTheLoggedInUserComesFromTheSession(): void
    {
        $this->writeAccount(['username' => 'user']);
        $this->writeAccount(['username' => 'another-user']);
        $session = new InMemorySessionFixture();
        $session->set(Users::SESSION_LOGGED_USER_KEY, 'another-user');
        $users = $this->users($session);

        $this->assertInstanceOf(User::class, $users->current());
        $this->assertSame($users->find('another-user'), $users->current());

        TestApplication::replaceService(Users::class, $users);
        $this->assertTrue($users->find('another-user')?->isLoggedIn());
        $this->assertFalse($users->find('user')?->isLoggedIn());
        $this->assertFalse(new User()->isLoggedIn());
    }

    public function testDeletedUsersAreNoLongerLoggedIn(): void
    {
        $this->writeAccount(['username' => 'user']);
        $session = new InMemorySessionFixture();
        $session->set(Users::SESSION_LOGGED_USER_KEY, 'user');
        $users = $this->users($session);

        $users->delete($this->user($users, 'user'));

        $this->assertNull($users->current());
    }

    public function testSavedUsersAreWrittenAndFound(): void
    {
        $users = $this->users();
        $user = $this->makeUser(['username' => 'user', 'fullname' => 'Test User']);

        $users->save($user);

        $this->assertSame('user', $this->readAccount('user')['username']);
        $this->assertSame('Test User', $this->readAccount('user')['fullname']);
        $this->assertSame($user, $users->find('user'));
        $this->assertCount(1, $users->where('fullname', 'Test User'));
    }

    public function testCreatedUsersAreWrittenOnlyWhenSaved(): void
    {
        $users = $this->users();
        $user = $users->create(['username' => 'user', 'fullname' => 'Test User', 'email' => 'user@example.com', 'role' => 'user', 'password' => 'a-new-password']);

        $this->assertCount(0, $users);

        $users->save($user);

        $this->assertSame($user, $users->find('user'));
        $this->assertTrue($user->verifyPassword('a-new-password'));
    }

    public function testPasswordsAreSavedOnlyAsHashes(): void
    {
        $user = $this->makeUser(['username' => 'user', 'fullname' => 'Test User']);
        $user->set('password', 'a-new-password');

        $this->users()->save($user);

        $content = FileSystem::read($this->accountsPath . '/user.yaml');

        $this->assertStringNotContainsString('a-new-password', $content);
        $this->assertStringContainsString('hash:', $content);
    }

    public function testThePasswordOfNewUsersIsNeverWritten(): void
    {
        $data = ['username' => 'user', 'fullname' => 'Test User', 'email' => 'user@example.com', 'password' => 'a-new-password'];
        $user = new User($data);

        $this->users()->save($user);

        $account = $this->readAccount('user');

        $this->assertArrayNotHasKey('password', $account);
        $this->assertTrue(password_verify('a-new-password', $account['hash']));
        $this->assertStringNotContainsString('a-new-password', FileSystem::read($this->accountsPath . '/user.yaml'));
    }

    /**
     * @param array<string, mixed> $data
     */
    #[TestWith([['username' => 'a']])]
    #[TestWith([['password' => 'short']])]
    #[TestWith([['email' => 'invalid']])]
    #[TestWith([['role' => 'ghost']])]
    public function testNewUsersAreCreatedOnlyWithValidCredentialsAndRole(array $data): void
    {
        $this->expectException(InvalidValueException::class);

        new User($data);
    }

    public function testNewUsersAreSavedOnlyIfAllTheirValuesAreValid(): void
    {
        $validationException = $this->captureException(ValidationException::class, fn() => $this->users()->save($this->makeUser(['username' => 'user'])));

        $this->assertSame('requiredValue', $validationException->getIdentifier());
        $this->assertFileDoesNotExist($this->accountsPath . '/user.yaml');
    }

    public function testExistingUsersAreSavedAlsoIfAValueNotModifiedIsNotValid(): void
    {
        $this->writeAccount(['username' => 'user']);
        $users = $this->users();
        $user = $this->user($users, 'user');

        $user->set('lastAccess', 1);
        $users->save($user);

        $this->assertSame(1, $this->readAccount('user')['lastAccess']);

        $user->set('fullname', '');

        $this->expectException(ValidationException::class);
        $users->save($user);
    }

    public function testUsersCannotBeSavedOrDeletedWithoutAUsername(): void
    {
        $users = $this->users();
        $user = $this->makeUser([]);

        $this->captureException(LogicException::class, static fn() => $users->save($user));
        $this->captureException(LogicException::class, static fn() => $users->delete($user));

        $this->assertSame(0, $users->count());
    }

    #[DataProvider('unsafeUsernameProvider')]
    public function testUsernamesCannotBeUsedToEscapeTheAccountsDirectory(string $username): void
    {
        $setUsername = function () use ($username): User {
            $user = $this->makeUser(['fullname' => 'Test User']);
            $user->set('username', $username);

            return $user;
        };

        // The username given to the constructor is not checked by the setter
        foreach ([$setUsername, fn(): User => $this->makeUser(['username' => $username, 'fullname' => 'Test User'])] as $make) {
            $this->captureException(Throwable::class, fn() => $this->users()->save($make()));
        }

        // The accounts directory is nested inside the temporary directory so that escaping it can be detected safely
        $this->assertSame([], iterator_to_array(FileSystem::listRecursive(TESTS_TMP_PATH, FileSystem::LIST_FILES), false));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUsernameProvider(): iterable
    {
        yield 'parent directory' => ['../escaped'];
        yield 'deep traversal' => ['../../../escaped'];
        yield 'absolute path' => ['/tmp/escaped'];
        yield 'subdirectory' => ['sub/directory'];
        yield 'backslash' => ['..\escaped'];
    }

    #[DataProvider('usedUsernameProvider')]
    public function testAccountsAreNotOverwrittenByOtherUsers(string $username): void
    {
        $this->writeAccount(['username' => 'user', 'fullname' => 'Test User']);

        // On case-insensitive file systems the account would be overwritten even if the case is different
        $exception = $this->captureException(UsernameAlreadyUsedException::class, fn() => $this->users()->save($this->makeUser(['username' => $username, 'fullname' => 'Another User'])));

        $this->assertSame('user.cannotCreate.alreadyExists', $exception->getTranslationKey());
        $this->assertSame('Test User', $this->readAccount('user')['fullname']);
        $this->assertSame(['user'], $this->users()->all()->keys());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function usedUsernameProvider(): iterable
    {
        yield 'same username' => ['user'];
        yield 'different case' => ['User'];
    }

    public function testUsersAreFoundByEmailIgnoringTheCase(): void
    {
        $this->writeAccount(['username' => 'no-email']);
        $this->writeAccount(['username' => 'user', 'email' => 'User@Example.test']);
        $users = $this->users();

        $this->assertSame($users->find('user'), $users->findByEmail('user@example.test'));
        $this->assertNull($users->findByEmail('missing@example.test'));
        $this->assertNull($users->findByEmail(''));
    }

    #[DataProvider('usedEmailProvider')]
    public function testEmailsMustBeUnique(string $email): void
    {
        $this->writeAccount(['username' => 'user', 'email' => 'user@example.test']);
        $this->writeAccount(['username' => 'another-user', 'email' => 'another-user@example.test']);
        $users = $this->users();
        $user = $this->user($users, 'another-user');
        $user->set('email', $email);

        $exception = $this->captureException(EmailAlreadyUsedException::class, static fn() => $users->save($user));

        $this->assertSame('user.cannotChangeEmail.alreadyUsed', $exception->getTranslationKey());
        $this->assertSame('another-user@example.test', $this->readAccount('another-user')['email']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function usedEmailProvider(): iterable
    {
        yield 'same address' => ['user@example.test'];
        yield 'different case' => ['USER@Example.test'];
    }

    public function testUsersCanChangeTheCaseOfTheirOwnEmail(): void
    {
        $this->writeAccount(['username' => 'user', 'email' => 'User@Example.test']);
        $users = $this->users();
        $user = $this->user($users, 'user');

        $user->set('email', 'user@example.test');
        $users->save($user);

        $this->assertSame('user@example.test', $this->readAccount('user')['email']);
    }

    public function testUsersWithAnEmailAlreadyDuplicatedCanBeSaved(): void
    {
        $this->writeAccount(['username' => 'user', 'email' => 'user@example.test']);
        $this->writeAccount(['username' => 'another-user', 'email' => 'user@example.test']);
        $users = $this->users();
        $user = $this->user($users, 'another-user');

        $user->set('lastAccess', 1);
        $users->save($user);

        $this->assertSame(1, $this->readAccount('another-user')['lastAccess']);
    }

    public function testDeletedUsersAreRemoved(): void
    {
        $this->writeAccount(['username' => 'user']);
        $this->writeAccount(['username' => 'another-user']);
        $users = $this->users();

        $users->delete($this->user($users, 'user'));

        $this->assertNull($users->find('user'));
        $this->assertSame(['another-user'], $users->all()->keys());
        $this->assertFileDoesNotExist($this->accountsPath . '/user.yaml');
    }

    public function testSavingAndDeletingDispatchEventsAroundTheAccountFile(): void
    {
        $eventDispatcher = new EventDispatcher();
        $users = $this->users(eventDispatcher: $eventDispatcher);
        $user = $this->makeUser(['username' => 'user', 'fullname' => 'Test User']);
        $events = [];

        foreach (['userBeforeSave', 'userAfterSave', 'userBeforeDelete', 'userAfterDelete'] as $name) {
            $eventDispatcher->on($name, function (UserBeforeSaveEvent|UserAfterSaveEvent|UserBeforeDeleteEvent|UserAfterDeleteEvent $event) use (&$events): void {
                $events[] = [$event->name(), $event->user(), FileSystem::exists($this->accountsPath . '/user.yaml')];
            });
        }

        $users->save($user);
        $users->delete($user);

        $this->assertSame([
            ['userBeforeSave', $user, false],
            ['userAfterSave', $user, true],
            ['userBeforeDelete', $user, true],
            ['userAfterDelete', $user, false],
        ], $events);
    }

    public function testReplacingTheImageDeletesThePreviousFileWhenSaving(): void
    {
        $this->createImage('old.png');
        $this->createImage('new.png');
        $this->writeAccount(['username' => 'user', 'image' => 'old.png']);
        $users = $this->users();
        $user = $this->user($users, 'user');

        $user->set('image', 'new.png');
        $this->assertFileExists($this->imagesPath . '/old.png');

        $users->save($user);
        $this->assertFileDoesNotExist($this->imagesPath . '/old.png');
        $this->assertFileExists($this->imagesPath . '/new.png');

        // The image is kept if it does not change
        $users->save($user);
        $this->assertFileExists($this->imagesPath . '/new.png');
    }

    public function testImagesAreKeptWhenTheUserCannotBeSaved(): void
    {
        $this->createImage('old.png');
        $this->createImage('new.png');
        $this->writeAccount(['username' => 'user', 'image' => 'old.png']);
        $users = $this->users();
        $user = $this->user($users, 'user');

        $user->set('image', 'new.png');
        $user->set('fullname', '');

        $this->captureException(ValidationException::class, static fn() => $users->save($user));

        $this->assertFileExists($this->imagesPath . '/old.png');
    }

    public function testDeletingTheImageSavesTheUser(): void
    {
        $this->createImage('avatar.png');
        $this->writeAccount(['username' => 'user', 'image' => 'avatar.png']);
        $users = $this->users();

        TestApplication::replaceService(Users::class, $users);

        $this->user($users, 'user')->deleteImage();

        $this->assertFileDoesNotExist($this->imagesPath . '/avatar.png');
        $this->assertNull($this->readAccount('user')['image'] ?? null);
    }

    public function testDeletingTheImageOfAUserWithoutOneKeepsTheUser(): void
    {
        $this->writeAccount(['username' => 'user', 'fullname' => 'Test User']);
        $users = $this->users();

        $users->deleteImage($this->user($users, 'user'));

        $this->assertSame('Test User', $this->readAccount('user')['fullname']);
        $this->assertNull($this->readAccount('user')['image'] ?? null);
    }

    public function testDeletingAUserDeletesTheirImage(): void
    {
        $this->createImage('avatar.png');
        $this->createImage('another.png');
        $this->writeAccount(['username' => 'user', 'image' => 'avatar.png']);
        $users = $this->users();

        $users->delete($this->user($users, 'user'));

        $this->assertFileDoesNotExist($this->imagesPath . '/avatar.png');
        $this->assertFileExists($this->imagesPath . '/another.png');
    }

    public function testDeletingAnImageNeverRemovesFilesOutsideTheImagesDirectory(): void
    {
        $this->createImage('outside.png', dirname($this->imagesPath));
        $this->writeAccount(['username' => 'user', 'image' => '../outside.png']);
        $users = $this->users();

        $users->delete($this->user($users, 'user'));

        $this->assertFileExists(dirname($this->imagesPath) . '/outside.png');
    }

    public function testTheApplicationProvidesItsUsers(): void
    {
        $this->assertSame('users', App::instance()->site()->content('users')->name());
    }

    private function user(Users $users, string $username): User
    {
        return $users->find($username) ?? $this->fail(sprintf('User "%s" was not found', $username));
    }
}
