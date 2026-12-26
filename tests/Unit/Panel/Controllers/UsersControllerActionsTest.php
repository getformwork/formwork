<?php

namespace Formwork\Tests\Unit\Panel\Controllers;

use Formwork\App;
use Formwork\Authentication\Authenticator;
use Formwork\Files\FileUploader;
use Formwork\Http\FileResponse;
use Formwork\Http\Files\UploadedFile;
use Formwork\Http\Response;
use Formwork\Panel\Controllers\UsersController;
use Formwork\Router\RouteParams;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use Formwork\Tests\Unit\Panel\BuildsPanelControllers;
use Formwork\Tests\Unit\Panel\BuildsUploads;
use Formwork\Tests\Unit\Users\BuildsUsers;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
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
    use BuildsUsers;

    protected function setUp(): void
    {
        parent::setUp();

        // `FieldFactory` is registered lazily by the schemes service loader
        App::instance()->getService(Schemes::class);

        $this->setUpUsers();

        foreach (['user' => 'admin', 'another-user' => 'admin', 'third-user' => 'editor'] as $username => $role) {
            $this->writeAccount(['username' => $username, 'fullname' => 'Test User', 'email' => "{$username}@example.test", 'role' => $role]);
        }

        FileSystem::write($this->imagesPath . '/user.png', 'image');
        FileSystem::createDirectory($this->imagesPath . '/nested');
        FileSystem::write(dirname($this->imagesPath) . '/secret.txt', 'secret');
    }

    protected function tearDown(): void
    {
        $this->closePanelSession();
        parent::tearDown();
    }

    /**
     * @param array<string, string> $params
     * @param string                $currentUser Username of the logged in user
     * @param array<string, mixed>  $expected
     * @param array<string, bool>   $accounts    Whether the account files must exist after the action
     * @param array<string, string> $server
     */
    #[DataProvider('actionOutcomeProvider')]
    public function testActionsRespondAsExpected(string $action, array $params, string $currentUser, array $expected, array $accounts = [], array $server = []): void
    {
        $controller = $this->controller($currentUser, server: $server);

        $this->assertOutcome($expected, $this->call($controller, $action, $params));

        foreach ($accounts as $username => $exists) {
            $exists ? $this->assertFileExists($this->accountsPath . "/{$username}.yaml") : $this->assertFileDoesNotExist($this->accountsPath . "/{$username}.yaml");
        }
    }

    /**
     * @return iterable<string, array<mixed>>
     */
    public static function actionOutcomeProvider(): iterable
    {
        $get = ['REQUEST_METHOD' => 'GET'];

        yield 'index' => ['index', [], 'user', ['status' => 200]];
        yield 'unknown users cannot be deleted' => ['delete', ['user' => 'missing'], 'user', ['to' => 'panel.users', 'notices' => ['error']]];
        yield 'users that cannot be deleted are kept' => ['delete', ['user' => 'another-user'], 'third-user', ['notices' => ['error']], ['another-user' => true]];
        yield 'users can be deleted' => ['delete', ['user' => 'another-user'], 'user', ['to' => 'panel.users', 'notices' => ['success']], ['another-user' => false, 'user' => true]];
        yield 'images of unknown users cannot be deleted' => ['deleteImage', ['user' => 'missing'], 'user', ['notices' => ['error']]];
        yield 'default images cannot be deleted' => ['deleteImage', ['user' => 'another-user'], 'user', ['to' => 'panel.users.profile', 'notices' => ['error']]];
        yield 'images of users that cannot be changed are kept' => ['deleteImage', ['user' => 'another-user'], 'third-user', ['to' => 'panel.users.profile', 'notices' => ['error']]];
        yield 'unknown profiles redirect to the users' => ['profile', ['user' => 'missing'], 'user', ['to' => 'panel.users', 'notices' => ['error']]];
        yield 'profiles that cannot be changed are not saved' => ['profile', ['user' => 'another-user'], 'third-user', ['notices' => ['error']]];
        yield 'profile' => ['profile', ['user' => 'another-user'], 'user', ['status' => 200], [], $get];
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

        $account = $this->readAccount('user');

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

        $this->assertSame('Test User', $this->readAccount('user')['fullname']);
    }

    public function testUsersCanSaveTheirOwnProfileKeepingTheirRole(): void
    {
        $this->assertOutcome(['notices' => ['success']], $this->saveProfile(['fullname' => 'Changed User', 'role' => 'admin'], null, editor: 'user'));

        $this->assertSame('Changed User', $this->readAccount('user')['fullname'] ?? null);
    }

    public function testUploadedImagesAreSquared(): void
    {
        $this->saveProfile([], $this->uploadedImage('image', 'avatar.png'));

        $account = $this->readAccount('user');
        [$width, $height] = getimagesize($this->imagesPath . '/' . $account['image']) ?: [0, 0];

        $this->assertSame($width, $height);
        $this->assertSame(App::instance()->config()->getInt('system.panel.userImageSize'), $width);
    }

    /**
     * @param array<string, string> $overrides
     */
    private function saveProfile(array $overrides, ?UploadedFile $image, string $editor = 'another-user'): Response
    {
        $uploader = $this->uploader([$this->imagesPath]);

        $controller = $this->makeController(
            UsersController::class,
            system: ['users' => ['paths' => ['images' => $this->imagesPath]]],
            input: ['fullname' => 'Test User', 'email' => 'user@example.test', 'language' => 'en', 'role' => 'admin', 'colorScheme' => 'light', ...$overrides],
            services: [FileUploader::class => $uploader],
            users: $this->usersLoggedInAs($editor),
            server: ['REQUEST_METHOD' => 'POST'],
            files: $image === null ? [] : ['image' => $image],
        );

        return $controller->profile(new RouteParams(['user' => 'user']), $uploader);
    }

    private function usersLoggedInAs(string $username): Users
    {
        $session = new InMemorySessionFixture();
        $session->set(Authenticator::SESSION_LOGGED_USER_KEY, $username);

        return $this->users($session);
    }

    private function responseFile(FileResponse $fileResponse): string
    {
        return (string) new ReflectionProperty(FileResponse::class, 'path')->getValue($fileResponse);
    }

    /**
     * @param array<string, string> $server
     */
    private function controller(string $currentUser = 'user', array $server = []): UsersController
    {
        return $this->makeController(
            UsersController::class,
            system: ['users' => ['paths' => ['images' => $this->imagesPath]]],
            users: $this->usersLoggedInAs($currentUser),
            server: $server,
        );
    }
}
