<?php

namespace Formwork\Tests\Unit\Panel\Controllers;

use Formwork\App;
use Formwork\Authentication\Authenticator;
use Formwork\Content\Model;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\FieldFactory;
use Formwork\Files\FileFactory;
use Formwork\Files\FileUploader;
use Formwork\Forms\FormData;
use Formwork\Http\Response;
use Formwork\Panel\Controllers\UsersController;
use Formwork\Panel\Modals\Modal;
use Formwork\Panel\Modals\Modals;
use Formwork\Parsers\Yaml;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use Formwork\Tests\Unit\Panel\BuildsPanelControllers;
use Formwork\Tests\Unit\Panel\ProvidesFormSaveCases;
use Formwork\Tests\Unit\Users\BuildsUsers;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Translations\Translations;
use Formwork\Users\Users;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(UsersController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class UsersControllerTest extends TestCase
{
    use BuildsPanelControllers;
    use BuildsUsers;
    use ProvidesFormSaveCases;

    private UsersController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsers();

        // `FieldFactory` is registered lazily by the schemes service loader
        App::instance()->getService(Schemes::class);
    }

    protected function tearDown(): void
    {
        $this->closePanelSession();
        parent::tearDown();
    }

    public function testAdministratorsCanCreateUsersWithAnyRole(): void
    {
        $response = $this->create('admin', $this->newUser(role: 'admin'));

        $this->assertOutcome(['notices' => ['success']], $response);
        $this->assertSame('admin', $this->savedUser('newuser')['role']);
    }

    public function testAdministratorsCanCreateUsersWithALimitedRole(): void
    {
        $this->create('admin', $this->newUser(role: 'editor'));

        $this->assertSame('editor', $this->savedUser('newuser')['role']);
    }

    #[DataProvider('submittedRoleProvider')]
    public function testNonAdministratorsCannotAssignARoleDifferentFromTheirOwn(?string $submittedRole): void
    {
        $response = $this->create('editor', $this->newUser(role: $submittedRole));

        $this->assertOutcome(['notices' => ['success']], $response);
        $this->assertSame('editor', $this->savedUser('newuser')['role']);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function submittedRoleProvider(): iterable
    {
        yield 'administrator' => ['admin'];
        yield 'own role' => ['editor'];
        yield 'missing role' => [null];
    }

    public function testNonAdministratorsCannotCreateAdministratorsBySubmittingTheRoleOfTheForm(): void
    {
        $this->create('editor', $this->newUser(role: 'admin'));

        $this->assertNotSame('admin', $this->savedUser('newuser')['role']);
    }

    public function testNonAdministratorsCannotSubmitUnknownRoles(): void
    {
        $response = $this->create('editor', $this->newUser(role: 'superuser'));

        $this->assertOutcome(['notices' => ['error']], $response);
        $this->assertFileDoesNotExist(FileSystem::joinPaths($this->accountsPath, 'newuser.yaml'));
    }

    public function testAdministratorsCannotAssignUnknownRoles(): void
    {
        $response = $this->create('admin', $this->newUser(role: 'superuser'));

        $this->assertOutcome(['notices' => ['error']], $response);
        $this->assertFileDoesNotExist(FileSystem::joinPaths($this->accountsPath, 'newuser.yaml'));
    }

    public function testExistingUsernamesAreNotOverwritten(): void
    {
        FileSystem::write(FileSystem::joinPaths($this->accountsPath, 'existing.yaml'), "username: existing\nrole: admin\n");

        $response = $this->create('admin', $this->newUser(role: 'editor', username: 'existing'));

        $this->assertOutcome(['notices' => ['error']], $response);
        $this->assertSame('admin', $this->savedUser('existing')['role']);
    }

    public function testUsernamesDifferingOnlyInCaseAreNotCreated(): void
    {
        FileSystem::write(FileSystem::joinPaths($this->accountsPath, 'existing.yaml'), "username: existing\nrole: admin\n");

        $response = $this->create('admin', $this->newUser(role: 'editor', username: 'Existing'));

        $this->assertOutcome(['notices' => ['error']], $response);
        // On case-insensitive file systems the account of the existing user would be overwritten
        $this->assertSame('admin', $this->savedUser('existing')['role']);
    }

    /**
     * @param array<string, list<string>|string> $overrides
     */
    #[DataProvider('invalidUserProvider')]
    public function testInvalidUsersAreNotSaved(array $overrides): void
    {
        $response = $this->create('admin', [...$this->newUser(role: 'editor'), ...$overrides]);

        $this->assertOutcome(['notices' => ['error']], $response);
        $this->assertSame(['current.yaml'], iterator_to_array(FileSystem::listFiles($this->accountsPath), false));
    }

    /**
     * @return iterable<string, array{array<string, list<string>|string>}>
     */
    public static function invalidUserProvider(): iterable
    {
        yield 'short username' => [['username' => 'ab']];
        yield 'username with a path' => [['username' => '../escape']];
        yield 'username starting with a digit' => [['username' => '1user']];
        yield 'short password' => [['password' => 'short']];
        yield 'invalid email' => [['email' => 'not an email']];
        yield 'missing full name' => [['fullname' => '']];
        yield 'unknown language' => [['language' => 'klingon']];
        yield 'array as role' => [['role' => ['admin']]];
    }

    public function testUsernamesCannotEscapeTheAccountsDirectory(): void
    {
        $this->create('admin', $this->newUser(role: 'editor', username: '../escape'));

        $this->assertFileDoesNotExist(FileSystem::joinPaths(dirname($this->accountsPath), 'escape.yaml'));
    }

    /**
     * Documents the current behavior of user saving: arrays are replaced (as in the other controllers), but, unlike pages,
     * files and options, the submitted values equal to the default ones are NOT excluded from the saved account file.
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $submitted
     * @param array<string, mixed> $expected  Expected subset of the saved data
     */
    #[DataProvider('userSaveProvider')]
    public function testUpdatingUsersReplacesArraysAndSavesTheSubmittedDefaultsToo(array $existing, array $submitted, array $expected): void
    {
        $app = App::instance();
        $user = $this->makeUser(['username' => 'subject', 'fullname' => 'Subject', ...$existing]);
        $scheme = new Scheme(
            'users.test',
            ['fields' => self::formSaveFields()],
            $app->getService(Translations::class),
            $app->getService(Schemes::class),
            $app->getService(FieldFactory::class),
        );
        new ReflectionProperty(Model::class, 'scheme')->setValue($user, $scheme);
        $users = $this->usersLoggedInAs('admin');
        $users->save($user);

        $this->controller = $this->makeController(UsersController::class, users: $users);

        $fields = $user->fields();
        $fields->setValues(['title' => 'untitled', ...$submitted], null);
        $this->assertTrue($fields->isValid());

        new ReflectionMethod($this->controller, 'updateUser')->invoke($this->controller, $user, new FormData($fields->extract('value')));

        $saved = $this->savedUser('subject');

        $this->assertSame($expected, array_intersect_key($saved, $expected));
        // Submitted values equal to the default ones are persisted, unlike in pages, files and options
        $this->assertArrayHasKey('title', $saved);
        // Values which have never been set are not
        $this->assertArrayNotHasKey('language', $saved);
        $this->assertSame('en', $user->language());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    public static function userSaveProvider(): iterable
    {
        yield 'scalar equal to the field default is still saved' => [[], [], ['title' => 'untitled']];
        yield 'scalar' => [[], ['title' => 'Hello'], ['title' => 'Hello']];
        yield 'keyed array key removed' => [['metadata' => ['en' => 'a', 'de' => 'b']], ['metadata' => ['en' => 'a']], ['metadata' => ['en' => 'a']]];
        yield 'list replaced' => [['tags' => ['a', 'b']], ['tags' => ['a']], ['tags' => ['a']]];
        yield 'nested array replaced' => [['nested' => ['a' => ['x' => 1, 'y' => 2]]], ['nested' => ['a' => ['x' => 1]]], ['nested' => ['a' => ['x' => 1]]]];
        yield 'dotted keyed array replaced' => [
            ['appearance' => ['metadata' => ['en' => 'a', 'de' => 'b'], 'mode' => 'dark']],
            ['appearance.metadata' => ['en' => 'a'], 'appearance.mode' => 'dark'],
            ['appearance' => ['metadata' => ['en' => 'a'], 'mode' => 'dark']],
        ];
        yield 'empty array is saved' => [['tags' => ['a']], ['tags' => []], ['tags' => []]];
    }

    /**
     * @return array<string, mixed>
     */
    private function newUser(?string $role, string $username = 'newuser'): array
    {
        return array_filter([
            'fullname' => 'New User',
            'username' => $username,
            'password' => 'a-long-password',
            'email'    => 'new@example.test',
            'language' => 'it',
            'role'     => $role,
        ], static fn(mixed $value): bool => $value !== null);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function create(string $currentRole, array $input): Response
    {
        $app = App::instance();

        $fields = $this->fields();
        $modal = $this->createStub(Modal::class);
        $modal->method('fields')->willReturn($fields);
        $modals = $this->createStub(Modals::class);
        $modals->method('get')->willReturn($modal);

        $this->controller = $this->makeController(
            UsersController::class,
            // Modal fields are named after the modal, so their values are submitted as `newUser[field]`
            input: ['newUser' => $input],
            services: [
                Modals::class       => $modals,
                FileUploader::class => $this->createStub(FileUploader::class),
                FileFactory::class  => $app->getService(FileFactory::class),
            ],
            users: $this->usersLoggedInAs($currentRole),
        );

        return $this->controller->create($this->userFactory());
    }

    private function fields(): FieldCollection
    {
        $fieldFactory = App::instance()->getService(FieldFactory::class);

        return new FieldCollection([
            'fullname' => $fieldFactory->make('newUser.fullname', ['type' => 'text', 'required' => true]),
            'username' => $fieldFactory->make('newUser.username', [
                'type'      => 'text',
                'required'  => true,
                'pattern'   => '[a-zA-Z][a-zA-Z0-9]*([\-._][a-zA-Z0-9]+)*',
                'minLength' => 3,
                'maxLength' => 20,
            ]),
            'password' => $fieldFactory->make('newUser.password', ['type' => 'password', 'required' => true, 'minLength' => 8]),
            'email'    => $fieldFactory->make('newUser.email', ['type' => 'email', 'required' => true]),
            'language' => $fieldFactory->make('newUser.language', ['type' => 'select', 'required' => true, 'options' => ['it' => 'Italian', 'de' => 'German']]),
            'role'     => $fieldFactory->make('newUser.role', ['type' => 'select', 'default' => 'editor', 'options' => ['admin' => 'Administrator', 'editor' => 'Editor']]),
        ]);
    }

    /**
     * Get the users with a logged in one, who has the given role
     */
    private function usersLoggedInAs(string $role): Users
    {
        $this->writeAccount(['username' => 'current', 'fullname' => 'Current User', 'role' => $role]);

        $session = new InMemorySessionFixture();
        $session->set(Authenticator::SESSION_LOGGED_USER_KEY, 'current');

        return $this->users($session);
    }

    /**
     * @return array<string, mixed>
     */
    private function savedUser(string $username): array
    {
        return Yaml::parseFile(FileSystem::joinPaths($this->accountsPath, $username . '.yaml'));
    }
}
