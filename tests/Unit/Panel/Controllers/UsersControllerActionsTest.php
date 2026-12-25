<?php

namespace Formwork\Tests\Unit\Panel\Controllers;

use Formwork\App;
use Formwork\Files\FileUploader;
use Formwork\Http\FileResponse;
use Formwork\Http\Files\UploadedFile;
use Formwork\Http\Response;
use Formwork\Panel\Controllers\UsersController;
use Formwork\Parsers\Yaml;
use Formwork\Router\RouteParams;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Panel\BuildsPanelControllers;
use Formwork\Tests\Unit\Panel\BuildsUploads;
use Formwork\Tests\Unit\Users\BuildsPasswordHashes;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\User;
use Formwork\Users\UserFactory;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

#[CoversClass(UsersController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class UsersControllerActionsTest extends TestCase
{
    use BuildsPanelControllers;
    use BuildsUploads;
    use BuildsPasswordHashes;

    private string $imagesPath;

    /**
     * @var list<string>
     */
    private array $existingUserImages = [];

    private ?Users $users = null;

    protected function setUp(): void
    {
        parent::setUp();

        // `FieldFactory` is registered lazily by the schemes service loader
        App::instance()->getService(Schemes::class);

        $this->imagesPath = TESTS_TMP_PATH . '/images';
        FileSystem::createDirectory($this->imagesPath);
        FileSystem::write($this->imagesPath . '/user.png', 'image');
        FileSystem::createDirectory(TESTS_TMP_PATH . '/images/nested');

        $this->existingUserImages = glob($this->userImagesPath() . '/*') ?: [];

        $secretFile = TESTS_TMP_PATH . '/secret.txt';
        FileSystem::write($secretFile, 'secret');
    }

    protected function tearDown(): void
    {
        // Images of the users are stored in the images directory of the application
        foreach (glob($this->userImagesPath() . '/*') ?: [] as $image) {
            if (!in_array($image, $this->existingUserImages, true)) {
                FileSystem::delete($image);
            }
        }

        foreach (['user', 'another-user', 'third-user'] as $username) {
            if (FileSystem::exists($this->accountFile($username))) {
                FileSystem::delete($this->accountFile($username));
            }
        }

        $this->closePanelSession();
        parent::tearDown();
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed>  $methods  Values returned by the methods of the current user
     * @param array<string, mixed>  $expected
     * @param array<string, bool>   $accounts Whether the account files must exist after the action
     * @param array<string, string> $server
     */
    #[DataProvider('actionOutcomeProvider')]
    public function testActionsRespondAsExpected(string $action, array $params, array $methods, array $expected, array $accounts = [], array $server = []): void
    {
        $controller = $this->controller(user: $this->stubUser(['panel.users' => true], $methods), server: $server);

        $this->assertOutcome($expected, $this->call($controller, $action, $params));

        foreach ($accounts as $username => $exists) {
            $exists ? $this->assertFileExists($this->accountFile($username)) : $this->assertFileDoesNotExist($this->accountFile($username));
        }
    }

    /**
     * @return iterable<string, array<mixed>>
     */
    public static function actionOutcomeProvider(): iterable
    {
        $get = ['REQUEST_METHOD' => 'GET'];

        yield 'index' => ['index', [], [], ['status' => 200]];
        yield 'unknown users cannot be deleted' => ['delete', ['user' => 'missing'], [], ['to' => 'panel.users', 'notices' => ['error']]];
        yield 'users that cannot be deleted are kept' => ['delete', ['user' => 'another-user'], ['canDeleteUser' => false], ['notices' => ['error']], ['another-user' => true]];
        yield 'users can be deleted' => ['delete', ['user' => 'another-user'], ['canDeleteUser' => true], ['to' => 'panel.users', 'notices' => ['success']], ['another-user' => false, 'user' => true]];
        yield 'images of unknown users cannot be deleted' => ['deleteImage', ['user' => 'missing'], [], ['notices' => ['error']]];
        yield 'default images cannot be deleted' => ['deleteImage', ['user' => 'another-user'], ['canChangeOptionsOf' => true], ['to' => 'panel.users.profile', 'notices' => ['error']]];
        yield 'images of users that cannot be changed are kept' => ['deleteImage', ['user' => 'another-user'], ['canChangeOptionsOf' => false], ['to' => 'panel.users.profile', 'notices' => ['error']]];
        yield 'unknown profiles redirect to the users' => ['profile', ['user' => 'missing'], [], ['to' => 'panel.users', 'notices' => ['error']]];
        yield 'profiles that cannot be changed are not saved' => ['profile', ['user' => 'another-user'], ['canChangeOptionsOf' => false], ['notices' => ['error']]];
        yield 'profile' => ['profile', ['user' => 'another-user'], [], ['status' => 200], [], $get];
    }

    public function testImagesAreServedFromTheImagesDirectory(): void
    {
        $response = $this->controller()->images(new RouteParams(['image' => 'user.png']));

        $this->assertInstanceOf(FileResponse::class, $response);
        $this->assertSame($this->imagesPath . '/user.png', $this->responseFile($response));
        $this->assertSame('private, max-age=31536000, immutable', $response->headers()->get('Cache-Control'));
    }

    #[DataProvider('unservedImageProvider')]
    public function testOnlyExistingImagesOfTheImagesDirectoryAreServed(string $image): void
    {
        $this->assertNotInstanceOf(FileResponse::class, $this->controller()->images(new RouteParams(['image' => $image])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unservedImageProvider(): iterable
    {
        yield 'missing' => ['missing.png'];
        yield 'absolute path' => ['/etc/passwd'];
        yield 'parent directory' => ['../secret.txt'];
        yield 'parent directory with a Windows separator' => ['..\secret.txt'];
        yield 'deep traversal' => [str_repeat('../', 20) . 'etc/passwd'];
        yield 'traversal after a directory' => ['nested/../../secret.txt'];
    }

    /**
     * @param array<string, string> $submitted
     * @param ?list<string>         $notices
     */
    #[DataProvider('profileSaveProvider')]
    public function testProfilesAreSavedOnlyWithAValidImage(array $submitted, ?string $image, ?array $notices, bool $saved): void
    {
        $upload = match ($image) {
            'png'   => $this->uploadedImage('image', 'avatar.png'),
            'text'  => $this->uploadedText('image', 'avatar.txt'),
            null    => null,
            default => $this->failedUpload((int) $image, 'image', 'avatar.png'),
        };

        $this->assertOutcome(['to' => 'panel.users.profile'] + ($notices === null ? [] : ['notices' => $notices]), $this->saveProfile($submitted, $upload));

        $account = Yaml::parseFile($this->accountFile('user'));

        $this->assertSame($saved, ($account['fullname'] ?? null) === 'Changed User');
        $this->assertSame($image === 'png', isset($account['image']));
    }

    /**
     * @return iterable<string, array{array<string, string>, ?string, ?list<string>, bool}>
     */
    public static function profileSaveProvider(): iterable
    {
        $changed = ['fullname' => 'Changed User'];

        yield 'with an image' => [$changed, 'png', ['success', 'success'], true];
        yield 'without an image' => [$changed, null, ['success'], true];
        yield 'with an image of a disallowed type' => [$changed, 'text', ['error'], false];
        yield 'with invalid fields' => [[...$changed, 'email' => 'not an email'], null, ['error'], false];
        // Users can change only their own password
        yield 'with the password of another user' => [[...$changed, 'password' => 'another-password'], null, ['error'], false];

        foreach (self::uploadErrorProvider() as $name => [$error]) {
            yield "with an image failing with a PHP error ($name)" => [$changed, (string) $error, ['error'], false];
        }
    }

    public function testUsersCannotChangeTheirOwnRole(): void
    {
        $this->assertOutcome(['notices' => ['error']], $this->saveProfile(['fullname' => 'Changed User', 'role' => 'editor'], null, editor: 'user'));

        $this->assertArrayNotHasKey('fullname', Yaml::parseFile($this->accountFile('user')));
    }

    public function testUsersCanSaveTheirOwnProfileKeepingTheirRole(): void
    {
        $this->assertOutcome(['notices' => ['success']], $this->saveProfile(['fullname' => 'Changed User', 'role' => 'admin'], null, editor: 'user'));

        $this->assertSame('Changed User', Yaml::parseFile($this->accountFile('user'))['fullname'] ?? null);
    }

    public function testUploadedImagesAreSquared(): void
    {
        $this->saveProfile([], $this->uploadedImage('image', 'avatar.png'));

        $account = Yaml::parseFile($this->accountFile('user'));
        [$width, $height] = getimagesize($this->userImagesPath() . '/' . $account['image']) ?: [0, 0];

        $this->assertSame($width, $height);
        $this->assertSame(App::instance()->config()->getInt('system.panel.userImageSize'), $width);
    }

    /**
     * @param array<string, string> $overrides
     */
    private function saveProfile(array $overrides, ?UploadedFile $image, string $editor = 'another-user'): Response
    {
        $uploader = $this->uploader([$this->userImagesPath()]);

        $controller = $this->makeController(
            UsersController::class,
            system: ['users' => ['paths' => ['accounts' => $this->accountsPath(), 'images' => $this->userImagesPath()]]],
            input: ['fullname' => 'Test User', 'email' => 'user@example.test', 'language' => 'en', 'role' => 'admin', 'colorScheme' => 'light', ...$overrides],
            services: [FileUploader::class => $uploader],
            user: $this->users()->get($editor),
            users: $this->usersWith($this->users()->get($editor)),
            server: ['REQUEST_METHOD' => 'POST'],
            files: $image === null ? [] : ['image' => $image],
        );

        return $controller->profile(new RouteParams(['user' => 'user']), $uploader);
    }

    /**
     * Get the users with the given one logged in
     */
    private function usersWith(?User $loggedIn): Users
    {
        $users = new class ($this->users()->toArray(), $this->users()->roles()) extends Users {
            public ?User $loggedIn = null;

            public function loggedIn(): ?User
            {
                return $this->loggedIn;
            }
        };

        $users->loggedIn = $loggedIn ?? $this->createStub(User::class);

        return $users;
    }

    /**
     * Create users and their account files, and return the users
     */
    private function users(): Users
    {
        if ($this->users !== null) {
            return $this->users;
        }

        $app = App::instance();
        $factory = $app->getService(UserFactory::class);

        if (!FileSystem::isDirectory($this->accountsPath(), assertExists: false)) {
            FileSystem::createDirectory($this->accountsPath(), recursive: true);
        }

        $users = [];

        foreach (['user', 'another-user', 'third-user'] as $username) {
            $user = $factory->make([
                'username'     => $username,
                'fullname'     => ucfirst($username),
                'email'        => "{$username}@example.test",
                'role'         => 'admin',
                'language'     => 'en',
                'passwordHash' => self::hashPassword('password'),
            ]);

            FileSystem::write($this->accountFile($username), "username: {$username}\n");
            $users[$username] = $user;
        }

        return $this->users = new Users($users, $app->getService(Users::class)->roles());
    }

    private function userImagesPath(): string
    {
        return App::instance()->config()->getString('system.users.paths.images');
    }

    private function accountsPath(): string
    {
        // Users are deleted from the accounts path of the application
        return App::instance()->config()->getString('system.users.paths.accounts');
    }

    private function accountFile(string $username): string
    {
        return $this->accountsPath() . "/{$username}.yaml";
    }

    private function responseFile(FileResponse $fileResponse): string
    {
        return (string) new ReflectionProperty(FileResponse::class, 'path')->getValue($fileResponse);
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $server
     */
    private function controller(?User $user = null, array $input = [], array $server = []): UsersController
    {
        return $this->makeController(
            UsersController::class,
            system: ['users' => ['paths' => ['accounts' => $this->accountsPath(), 'images' => $this->imagesPath]]],
            input: $input,
            user: $user,
            users: $this->usersWith($user),
            server: $server,
        );
    }
}
