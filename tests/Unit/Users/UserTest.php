<?php

namespace Formwork\Tests\Unit\Users;

use Formwork\App;
use Formwork\Data\Exceptions\InvalidValueException;
use Formwork\Files\FileFactory;
use Formwork\Images\Image;
use Formwork\Tests\TestApplication;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\ColorScheme;
use Formwork\Users\Exceptions\UserImageNotFoundException;
use Formwork\Users\User;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;
use UnexpectedValueException;
use ValueError;

#[CoversClass(User::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class UserTest extends TestCase
{
    use BuildsUsers;
    use BuildsPasswordHashes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsers();
    }

    public function testDefaultsAreApplied(): void
    {
        $user = $this->makeUser(['username' => 'user']);

        $this->assertSame('user', $user->username());
        $this->assertSame('', $user->fullname());
        $this->assertSame('', $user->email());
        $this->assertSame('en', $user->language());
        $this->assertSame('user', $user->get('role'));
        $this->assertSame('auto', $user->get('colorScheme'));
        $this->assertNull($user->get('lastAccess'));
        $this->assertSame(['username' => 'user'], $user->data());

        // The fields of the scheme have the same values
        $this->assertSame('en', $user->fields()->get('language')?->value());
    }

    public function testGivenDataOverridesTheDefaults(): void
    {
        $user = $this->makeUser(['username' => 'user', 'language' => 'it', 'fullname' => 'Test User', 'email' => 'user@example.test']);

        $this->assertSame('it', $user->language());
        $this->assertSame('Test User', $user->fullname());
        $this->assertSame('user@example.test', $user->email());
    }

    public function testDottedDataKeysAreExpanded(): void
    {
        $user = $this->makeUser(['username' => 'user', 'preferences.theme' => 'dark']);

        $this->assertSame('dark', $user->get('preferences.theme'));
    }

    public function testPasswordHashIsNeverExposed(): void
    {
        $user = $this->makeUser(['username' => 'user', 'hash' => self::hashPassword('secret-password')]);

        $this->assertArrayNotHasKey('hash', $user->toArray());
        $this->assertArrayNotHasKey('hash', $user->__debugInfo());
        $this->assertStringNotContainsString('$2y$', (string) json_encode($user->toArray()));
        $this->assertStringNotContainsString('$2y$', print_r($user, true));
    }

    public function testPasswordHashCannotBeRead(): void
    {
        $user = $this->makeUser(['username' => 'user', 'hash' => self::hashPassword('secret-password')]);

        $this->expectException(LogicException::class);
        $user->get('hash');
    }

    public function testPasswordsAreHashedWhenSet(): void
    {
        $user = $this->makeUser(['username' => 'user']);

        $user->set('password', 'a-new-password');

        $this->assertTrue($user->verifyPassword('a-new-password'));
        $this->assertFalse($user->verifyPassword('another-password'));
        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    public function testShortPasswordsAreRejected(): void
    {
        $user = $this->makeUser(['username' => 'user']);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('at least 8 characters');
        $user->set('password', 'short');
    }

    public function testTooLongPasswordsAreRejectedAsInvalidValues(): void
    {
        $user = $this->makeUser(['username' => 'user', 'hash' => self::hashPassword('original-password')]);

        $invalidValueException = $this->captureException(InvalidValueException::class, static fn() => $user->set('password', str_repeat('a', 73)));
        $this->assertSame('Password exceeds the maximum supported length', $invalidValueException->getMessage());

        $this->assertTrue($user->verifyPassword('original-password'));
    }

    public function testPasswordsWithANullByteAreRejectedAsInvalidValues(): void
    {
        $user = $this->makeUser(['username' => 'user']);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Password cannot contain null bytes');

        $user->set('password', "pass\0word-long");
    }

    public function testPasswordsWithTheMinimumLengthAreAccepted(): void
    {
        $user = $this->makeUser(['username' => 'user']);

        $user->set('password', '12345678');

        $this->assertTrue($user->verifyPassword('12345678'));
    }

    public function testRejectedPasswordsDoNotReplaceTheCurrentOne(): void
    {
        $user = $this->makeUser(['username' => 'user', 'hash' => self::hashPassword('original-password')]);

        $this->captureException(InvalidValueException::class, static fn() => $user->set('password', 'short'));

        $this->assertTrue($user->verifyPassword('original-password'));
    }

    #[DataProvider('passwordProvider')]
    public function testUsersWithoutAPasswordCannotVerifyOne(string $password): void
    {
        $user = $this->makeUser(['username' => 'user']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('User "user" has no password hash set');
        $user->verifyPassword($password);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function passwordProvider(): iterable
    {
        yield 'any password' => ['anything'];
        yield 'empty password' => [''];
    }

    #[DataProvider('validUsernameProvider')]
    public function testUsernamesCanBeSetOnNewUsers(string $username): void
    {
        $user = $this->makeUser([]);

        $user->set('username', $username);

        $this->assertSame($username, $user->username());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validUsernameProvider(): iterable
    {
        yield 'letters' => ['user'];
        yield 'with digits' => ['alice42'];
        yield 'with separators' => ['user.name_surname-1'];
    }

    #[DataProvider('usernameLengthProvider')]
    public function testUsernamesMustHaveAnAllowedLength(string $username): void
    {
        $user = $this->makeUser([]);

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageMatches('/^Username must be between \d+ and \d+ characters long$/');
        $user->set('username', $username);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function usernameLengthProvider(): iterable
    {
        yield 'too short' => ['ab'];
        yield 'too long' => [str_repeat('a', 100)];
    }

    public function testUsernamesCannotBeChanged(): void
    {
        $user = $this->makeUser(['username' => 'user']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Cannot change username of an existing user');
        $user->set('username', 'another-user');
    }

    public function testUsernamesMustNotContainPathSeparators(): void
    {
        $user = $this->makeUser([]);

        $this->expectException(InvalidValueException::class);
        $user->set('username', '../escaped');
    }

    #[DataProvider('emailProvider')]
    public function testEmailsAreValidated(string $email, bool $valid): void
    {
        $user = $this->makeUser(['username' => 'user']);

        if (!$valid) {
            $this->expectException(InvalidValueException::class);
        }

        $user->set('email', $email);

        $this->assertSame($email, $user->data()['email']);
    }

    public function testGettersReflectTheEmailChangedThroughTheSetter(): void
    {
        $user = $this->makeUser(['username' => 'user', 'email' => 'old@example.test']);

        $user->set('email', 'new@example.test');

        $this->assertSame('new@example.test', $user->email());
        $this->assertSame('new@example.test', $user->get('email'));
        $this->assertSame('new@example.test', $user->toArray()['email']);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function emailProvider(): iterable
    {
        yield 'simple' => ['user@example.test', true];
        yield 'with plus' => ['user+tag@example.test', true];
        yield 'subdomain' => ['user@mail.example.test', true];
        yield 'missing at sign' => ['user.example.test', false];
        yield 'missing domain' => ['user@', false];
        yield 'missing local part' => ['@example.test', false];
        yield 'whitespace' => ['test user@example.test', false];
        yield 'two at signs' => ['user@@example.test', false];
        yield 'empty' => ['', false];
        yield 'line break' => ["user@example.test\nBcc: other@example.test", false];
    }

    public function testRolesMustExist(): void
    {
        $user = $this->makeUser(['username' => 'user']);

        $user->set('role', 'editor');
        $this->assertSame('editor', $user->role()->id());

        $this->expectException(InvalidValueException::class);
        $user->set('role', 'superuser');
    }

    public function testRejectedRolesDoNotChangeTheCurrentOne(): void
    {
        $user = $this->makeUser(['username' => 'user', 'role' => 'editor']);

        $this->captureException(InvalidValueException::class, static fn() => $user->set('role', 'superuser'));

        $this->assertSame('editor', $user->role()->id());
    }

    public function testRoleIsResolvedFromTheAvailableOnes(): void
    {
        $user = $this->makeUser(['username' => 'user', 'role' => 'admin']);

        $this->assertSame('admin', $user->role()->id());
    }

    public function testUsersWithAnUnknownRoleReportTheProblem(): void
    {
        $user = $this->makeUser(['username' => 'user', 'role' => 'ghost']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('invalid role assigned: "ghost"');
        $user->role();
    }

    public function testUsersWithoutARoleReportTheProblem(): void
    {
        $user = $this->makeUser(['username' => 'user', 'role' => null]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('has no role assigned');
        $user->role();
    }

    public function testPermissionsComeFromTheRole(): void
    {
        $user = $this->makeUser(['username' => 'user', 'role' => 'admin']);
        $editor = $this->makeUser(['username' => 'another-user', 'role' => 'editor']);

        $this->assertTrue($user->permissions()->has('panel.users.create'));
        $this->assertFalse($editor->permissions()->has('panel.users.create'));
        $this->assertTrue($editor->permissions()->has('panel.pages.create'));
    }

    public function testAdministratorsAreRecognizedByTheirRole(): void
    {
        $this->assertTrue($this->makeUser(['username' => 'user', 'role' => 'admin'])->isAdmin());
        $this->assertFalse($this->makeUser(['username' => 'another-user', 'role' => 'editor'])->isAdmin());
    }

    public function testColorSchemeIsResolved(): void
    {
        $this->assertSame(ColorScheme::Auto, $this->makeUser(['username' => 'user'])->colorScheme());
        $this->assertSame(ColorScheme::Dark, $this->makeUser(['username' => 'another-user', 'colorScheme' => 'dark'])->colorScheme());
    }

    public function testInvalidColorSchemesAreReported(): void
    {
        $user = $this->makeUser(['username' => 'user', 'colorScheme' => 'sepia']);

        $this->expectException(ValueError::class);
        $user->colorScheme();
    }

    public function testUsersWithoutImagesHaveNoImage(): void
    {
        $this->assertNull($this->makeUser(['username' => 'user'])->image());
        $this->assertNull($this->makeUser(['username' => 'another-user', 'image' => 'missing.png'])->image());
    }

    public function testImagesAreLoadedFromTheImagesDirectory(): void
    {
        $this->createImage('avatar.png');

        $image = $this->makeUser(['username' => 'user', 'image' => 'avatar.png'])->image();

        $this->assertInstanceOf(Image::class, $image);
        $this->assertSame($this->imagesPath . '/avatar.png', $image->path());
    }

    public function testNonImageFilesCannotBeUsedAsImages(): void
    {
        FileSystem::write($this->imagesPath . '/notes.txt', 'text');
        $user = $this->makeUser(['username' => 'user', 'image' => 'notes.txt']);

        $this->expectException(UserImageNotFoundException::class);
        $user->image();
    }

    #[DataProvider('traversingImageProvider')]
    public function testImageNamesCannotPointOutsideTheImagesDirectory(string $name): void
    {
        $user = $this->makeUser(['username' => 'user']);

        try {
            $user->set('image', $name);
        } catch (Throwable) {
            $this->expectNotToPerformAssertions();

            return;
        }

        $this->assertNull($user->image(), 'A traversing image name must not resolve to a file');
        $this->assertStringNotContainsString('..', (string) $user->get('image'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function traversingImageProvider(): iterable
    {
        yield 'parent directory' => ['../outside.png'];
        yield 'deep traversal' => ['../../../outside.png'];
        yield 'subdirectory' => ['nested/avatar.png'];
    }

    public function testImageFilesInOtherDirectoriesWithTheSamePrefixAreRejected(): void
    {
        $siblingPath = $this->imagesPath . '-other';
        FileSystem::createDirectory($siblingPath);
        $this->createImage('avatar.png', $siblingPath);
        $file = App::instance()->getService(FileFactory::class)->make($siblingPath . '/avatar.png');
        $user = $this->makeUser(['username' => 'user']);

        $this->expectException(LogicException::class);
        $user->set('image', $file);
    }

    public function testImagesFromTheImagesDirectoryAreStoredByName(): void
    {
        $this->createImage('avatar.png');
        $file = App::instance()->getService(FileFactory::class)->make($this->imagesPath . '/avatar.png');
        $user = $this->makeUser(['username' => 'user']);

        $user->set('image', $file);

        $this->assertSame('avatar.png', $user->data()['image']);
    }

    public function testReplacedImagesAreLoadedAgain(): void
    {
        $this->createImage('old.png');
        $this->createImage('new.png');
        $user = $this->makeUser(['username' => 'user', 'image' => 'old.png']);
        $this->assertSame('old.png', $user->image()?->name());

        $user->set('image', 'new.png');
        $this->assertSame('new.png', $user->image()?->name());

        $user->set('image', null);
        $this->assertNull($user->image());

        // The files are deleted only when the user is saved
        $this->assertFileExists($this->imagesPath . '/old.png');
    }

    public function testUsersCanBeSavedAndDeletedFromThemselves(): void
    {
        $this->writeAccount(['username' => 'user', 'fullname' => 'User']);
        $users = $this->users();
        TestApplication::replaceService(Users::class, $users);

        $user = $users->find('user') ?? $this->fail('The user should exist');
        $user->set('fullname', 'Another User');
        $user->save();

        $this->assertSame('Another User', $this->readAccount('user')['fullname']);

        $user->delete();

        $this->assertNull($users->find('user'));
        $this->assertFileDoesNotExist($this->accountsPath . '/user.yaml');
    }
}
