<?php

namespace Formwork\Tests\Unit\Panel\Controllers;

use Formwork\App;
use Formwork\Authentication\Authenticator;
use Formwork\Authentication\RateLimiter;
use Formwork\Events\EventDispatcher;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Http\Session\CsrfToken;
use Formwork\Log\Registry;
use Formwork\Panel\Controllers\RegisterController;
use Formwork\Panel\Events\PanelLoggedInEvent;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use Formwork\Tests\Unit\Panel\BuildsPanelControllers;
use Formwork\Tests\Unit\Users\BuildsUsers;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(RegisterController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class RegisterControllerTest extends TestCase
{
    use BuildsPanelControllers;
    use BuildsUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsers();
    }

    protected function tearDown(): void
    {
        $this->closePanelSession();
        parent::tearDown();
    }

    public function testRegistrationIsNotAvailableWhenUsersExist(): void
    {
        $response = $this->register(usersExist: true);

        $this->assertOutcome(['to' => 'panel.index'], $response);
    }

    public function testUsersAreNotCreatedWhenUsersExist(): void
    {
        $this->register(self::validInput(), usersExist: true);

        $this->assertFileDoesNotExist($this->accountsPath . '/newadmin.yaml');
    }

    public function testRegistrationFormGeneratesACsrfToken(): void
    {
        $this->register(method: 'GET');

        $this->assertInstanceOf(Request::class, $this->panelRequest);
        $this->assertTrue(new CsrfToken($this->panelRequest)->has('panel'));
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('invalidInputProvider')]
    public function testInvalidFormsAreRejectedWithoutCreatingUsers(array $input): void
    {
        $response = $this->register($input);

        $this->assertSame(ResponseStatus::UnprocessableEntity, $response->status());
        $this->assertFileDoesNotExist($this->accountsPath . '/newadmin.yaml');
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidInputProvider(): iterable
    {
        yield 'empty' => [[]];
        yield 'missing password' => [['fullname' => 'New Admin', 'username' => 'newadmin', 'email' => 'admin@example.test', 'language' => 'en']];
        yield 'short password' => [[...self::validInput(), 'password' => 'short']];
        yield 'invalid username' => [[...self::validInput(), 'username' => '1admin']];
        yield 'short username' => [[...self::validInput(), 'username' => 'ab']];
        yield 'invalid email' => [[...self::validInput(), 'email' => 'not an email']];
    }

    public function testFirstUserIsRegisteredAsAdministratorAndLoggedIn(): void
    {
        $events = new EventDispatcher();
        $loggedIn = [];
        $events->on('panelLoggedIn', function (PanelLoggedInEvent $event) use (&$loggedIn): void {
            $loggedIn[] = $event->user();
        });

        $session = new InMemorySessionFixture();

        $response = $this->register(self::validInput(), session: $session, services: [EventDispatcher::class => $events]);

        $this->assertOutcome(['to' => 'panel.index'], $response);
        $this->assertSame('admin', $this->readAccount('newadmin')['role']);
        $this->assertSame('newadmin', $session->get(Authenticator::SESSION_LOGGED_USER_KEY));
        $this->assertCount(1, $loggedIn);
        $this->assertSame('newadmin', $loggedIn[0]->username());
    }

    public function testRegistrationFormIsDisplayed(): void
    {
        $this->assertOutcome(['status' => 200], $this->register(method: 'GET'));
    }

    /**
     * @return array<string, string>
     */
    private static function validInput(): array
    {
        return ['fullname' => 'New Admin', 'username' => 'newadmin', 'password' => 'a-long-password', 'email' => 'admin@example.test', 'language' => 'en'];
    }

    /**
     * @param array<string, string> $input
     * @param array<string, object> $services
     */
    private function register(array $input = [], string $method = 'POST', bool $usersExist = false, ?InMemorySessionFixture $session = null, array $services = []): Response
    {
        if ($usersExist) {
            $this->writeAccount(['username' => 'user']);
        }

        $app = App::instance();
        $schemes = $app->getService(Schemes::class);

        if (!$schemes->has('forms.register')) {
            $schemes->loadFromPath(TestInstallation::systemPath() . '/panel/schemes');
        }

        $controller = $this->makeController(
            RegisterController::class,
            input: $input,
            services: $services,
            server: ['REQUEST_METHOD' => $method],
        );

        $session ??= new InMemorySessionFixture();
        $users = $this->users($session);
        $rateLimiter = new RateLimiter(new Registry(TESTS_TMP_PATH . '/attempts.json'), 10, 300, TESTS_TMP_PATH, $this->panelRequest ?? new Request());

        return $controller->register($schemes, $this->userFactory(), $users, new Authenticator($users, $session, $rateLimiter));
    }
}
