<?php

namespace Formwork\Tests\Unit\Panel\Controllers;

use Formwork\App;
use Formwork\Authentication\Authenticator;
use Formwork\Authentication\Exceptions\AuthenticationFailedException;
use Formwork\Authentication\Exceptions\RateLimitExceededException;
use Formwork\Authentication\Exceptions\UserNotLoggedException;
use Formwork\Events\EventDispatcher;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Http\Session\CsrfToken;
use Formwork\Panel\Controllers\AuthenticationController;
use Formwork\Panel\Events\PanelBeforeLoginEvent;
use Formwork\Panel\Events\PanelLoggedInEvent;
use Formwork\Panel\Events\PanelLoggedOutEvent;
use Formwork\Panel\Events\PanelLoginFailedEvent;
use Formwork\Panel\PendingLogin;
use Formwork\Schemes\Schemes;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Tests\Unit\Panel\BuildsPanelControllers;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\User;
use Formwork\Users\UserFactory;
use Formwork\Users\Users;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(AuthenticationController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class AuthenticationControllerTest extends TestCase
{
    use BuildsPanelControllers;

    protected function tearDown(): void
    {
        $this->closePanelSession();
        parent::tearDown();
    }

    public function testLoggedInUsersAreRedirectedToThePanel(): void
    {
        $response = $this->login(method: 'GET', user: $this->createStub(User::class), previousSession: true);

        $this->assertOutcome(['to' => 'panel.index'], $response);
    }

    public function testInvalidFormsAreReportedWithoutAuthenticating(): void
    {
        $authenticator = $this->createMock(Authenticator::class);
        $authenticator->expects($this->never())->method('verifyCredentials');

        $this->login(['login' => '', 'password' => ''], authenticator: $authenticator);

        $this->assertSame('error', $this->firstNotificationType());
    }

    public function testCredentialsAreVerifiedByTheAuthenticator(): void
    {
        $authenticator = $this->createMock(Authenticator::class);
        $user = $this->createStub(User::class);
        $authenticator->expects($this->once())->method('verifyCredentials')->with('admin', 'secret')->willReturn($user);
        $authenticator->expects($this->once())->method('completeLogin')->with($user);

        $response = $this->login(['login' => 'admin', 'password' => 'secret'], authenticator: $authenticator);

        $this->assertOutcome(['to' => 'panel.index'], $response);
    }

    public function testLoginDispatchesAnEvent(): void
    {
        $user = $this->createStub(User::class);
        $authenticator = $this->createStub(Authenticator::class);
        $authenticator->method('verifyCredentials')->willReturn($user);
        $events = new EventDispatcher();
        $dispatched = [];
        $events->on('panelLoggedIn', function (PanelLoggedInEvent $event) use (&$dispatched): void {
            $dispatched[] = $event->user();
        });

        $this->login(['login' => 'admin', 'password' => 'secret'], authenticator: $authenticator, services: [EventDispatcher::class => $events]);

        $this->assertSame([$user], $dispatched);
    }

    public function testLoginStepsSuspendTheLogin(): void
    {
        $authenticator = $this->createMock(Authenticator::class);
        $authenticator->method('verifyCredentials')->willReturn($this->createStub(User::class));
        $authenticator->expects($this->never())->method('completeLogin');
        $events = new EventDispatcher();
        $loggedIn = 0;
        $events->on('panelBeforeLogin', fn(PanelBeforeLoginEvent $event) => $event->addStep('panel.pages'));
        $events->on('panelLoggedIn', function () use (&$loggedIn): void {
            ++$loggedIn;
        });

        $response = $this->login(['login' => 'admin', 'password' => 'secret'], authenticator: $authenticator, services: [EventDispatcher::class => $events]);

        $this->assertOutcome(['to' => 'panel.pages'], $response);
        $this->assertSame(0, $loggedIn);
        $this->assertTrue($this->panelRequest?->session()->has(PendingLogin::SESSION_PENDING_LOGIN_KEY));
    }

    public function testPendingLoginsAreSentToTheirCurrentStep(): void
    {
        $user = $this->user();
        $authenticator = $this->createMock(Authenticator::class);
        $authenticator->expects($this->never())->method('completeLogin');

        $controller = $this->makeController(AuthenticationController::class, server: ['REQUEST_METHOD' => 'GET']);
        $pendingLogin = $this->pendingLogin($user);
        $pendingLogin->start($user, ['panel.pages', 'panel.files']);
        $pendingLogin->completeStep('panel.pages');

        $this->assertOutcome(['to' => 'panel.files'], $controller->login($this->schemes(), $authenticator, $pendingLogin));
    }

    public function testPendingLoginsAreCompletedOnceAllStepsAreCompleted(): void
    {
        $user = $this->user();
        $authenticator = $this->createMock(Authenticator::class);
        $authenticator->expects($this->once())->method('completeLogin')->with($user);
        $events = new EventDispatcher();
        $dispatched = [];
        $events->on('panelLoggedIn', function (PanelLoggedInEvent $event) use (&$dispatched): void {
            $dispatched[] = $event->user();
        });

        $controller = $this->makeController(AuthenticationController::class, services: [EventDispatcher::class => $events], server: ['REQUEST_METHOD' => 'GET']);
        $pendingLogin = $this->pendingLogin($user);
        $pendingLogin->start($user, ['panel.pages']);
        $pendingLogin->completeStep('panel.pages');

        $this->assertOutcome(['to' => 'panel.index'], $controller->login($this->schemes(), $authenticator, $pendingLogin));
        $this->assertSame([$user], $dispatched);
        $this->assertFalse($this->panelRequest?->session()->has(PendingLogin::SESSION_PENDING_LOGIN_KEY));
    }

    public function testLogoutCancelsThePendingLogin(): void
    {
        $user = $this->user();
        $controller = $this->controller($user);
        $pendingLogin = $this->pendingLogin($user);
        $pendingLogin->start($user, ['panel.pages']);

        $controller->logout($this->createStub(Authenticator::class), $pendingLogin);

        $this->assertFalse($this->panelRequest?->session()->has(PendingLogin::SESSION_PENDING_LOGIN_KEY));
    }

    public function testLoginRedirectsToTheRequestedPageOnce(): void
    {
        $authenticator = $this->createStub(Authenticator::class);
        $authenticator->method('verifyCredentials')->willReturn($this->createStub(User::class));

        $controller = $this->makeController(AuthenticationController::class, input: ['login' => 'admin', 'password' => 'secret']);
        $this->panelRequest?->session()->set(AuthenticationController::SESSION_REDIRECT_KEY, '/pages/');

        $response = $controller->login($this->schemes(), $authenticator, $this->pendingLogin());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/panel/pages/', $response->headers()->get('Location'));
        $this->assertFalse($this->panelRequest?->session()->has(AuthenticationController::SESSION_REDIRECT_KEY));
    }

    public function testFailedAuthenticationIsReported(): void
    {
        $authenticator = $this->createStub(Authenticator::class);
        $authenticator->method('verifyCredentials')->willThrowException(new AuthenticationFailedException('Failed'));

        $response = $this->login(['login' => 'admin', 'password' => 'wrong'], authenticator: $authenticator);

        $this->assertSame(ResponseStatus::OK, $response->status());
        $this->assertSame('error', $this->firstNotificationType());
    }

    public function testFailedAuthenticationDispatchesAnEvent(): void
    {
        $authenticator = $this->createStub(Authenticator::class);
        $authenticator->method('verifyCredentials')->willThrowException(new AuthenticationFailedException('Failed'));
        $events = new EventDispatcher();
        $dispatched = [];
        $events->on('panelLoginFailed', function (PanelLoginFailedEvent $event) use (&$dispatched): void {
            $dispatched[] = $event->login();
        });

        $this->login(['login' => 'admin', 'password' => 'wrong'], authenticator: $authenticator, services: [EventDispatcher::class => $events]);

        $this->assertSame(['admin'], $dispatched);
    }

    public function testRateLimitedLoginsGetAStatusAndARetryHeader(): void
    {
        $authenticator = $this->createStub(Authenticator::class);
        $authenticator->method('verifyCredentials')->willThrowException(new RateLimitExceededException('Too many', 630));

        $response = $this->login(['login' => 'admin', 'password' => 'secret'], authenticator: $authenticator);

        $this->assertSame(ResponseStatus::TooManyRequests, $response->status());
        $this->assertSame('630', $response->headers()->get('Retry-After'));
        // The reset time is shown in rounded minutes
        $this->assertSame(['error' => ['Too many login attempts. Please try again in 11 minutes.']], $this->panelRequest?->session()->messages()->getAll());
    }

    #[DataProvider('csrfRegeneratingOutcomeProvider')]
    public function testLoginAttemptsReachingTheAuthenticatorRegenerateTheCsrfToken(bool $rateLimited): void
    {
        $authenticator = $this->createStub(Authenticator::class);
        if ($rateLimited) {
            $authenticator->method('verifyCredentials')->willThrowException(new RateLimitExceededException('Too many', 600));
        } else {
            $authenticator->method('verifyCredentials')->willReturn($this->createStub(User::class));
        }

        $controller = $this->makeController(AuthenticationController::class, input: ['login' => 'admin', 'password' => 'secret']);
        $this->assertInstanceOf(Request::class, $this->panelRequest);
        $csrfToken = new CsrfToken($this->panelRequest);
        $previous = $csrfToken->generate('panel');

        $controller->login($this->schemes(), $authenticator, $this->pendingLogin());

        $this->assertNotNull($csrfToken->get('panel'));
        $this->assertNotSame($previous, $csrfToken->get('panel'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function csrfRegeneratingOutcomeProvider(): iterable
    {
        yield 'successful login' => [false];
        yield 'rate limited login' => [true];
    }

    public function testLogoutDestroysTheCsrfToken(): void
    {
        $controller = $this->controller($this->createStub(User::class));
        $this->assertInstanceOf(Request::class, $this->panelRequest);
        $csrfToken = new CsrfToken($this->panelRequest);
        $csrfToken->generate('panel');

        $controller->logout($this->createStub(Authenticator::class), $this->pendingLogin());

        $this->assertFalse($csrfToken->has('panel'));
    }

    public function testLogoutLogsTheUserOutAndRedirectsToThePanel(): void
    {
        $authenticator = $this->createMock(Authenticator::class);
        $authenticator->expects($this->once())->method('logout');

        $response = $this->controller()->logout($authenticator, $this->pendingLogin());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(ResponseStatus::Found, $response->status());
        $this->assertStringEndsWith('/route/panel.index', $response->headers()->get('Location', ''));
    }

    public function testLogoutNotifiesTheUser(): void
    {
        $controller = $this->controller();

        $controller->logout($this->createStub(Authenticator::class), $this->pendingLogin());

        $notifications = $this->panelRequest?->session()->messages()->getAll() ?? [];

        $this->assertSame(['info'], array_keys($notifications));
    }

    public function testLogoutDispatchesAnEvent(): void
    {
        $user = $this->createStub(User::class);
        $events = new EventDispatcher();
        $dispatched = [];
        $events->on('panelLoggedOut', function (PanelLoggedOutEvent $event) use (&$dispatched): void {
            $dispatched[] = $event->user();
        });

        $this->controller($user, services: [EventDispatcher::class => $events])->logout($this->createStub(Authenticator::class), $this->pendingLogin());

        $this->assertSame([$user], $dispatched);
    }

    public function testLogoutCanRedirectToTheHomePage(): void
    {
        $response = $this->controller(system: ['panel' => ['logoutRedirect' => 'home']])->logout($this->createStub(Authenticator::class), $this->pendingLogin());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringEndsWith('/', $response->headers()->get('Location', ''));
        $this->assertStringNotContainsString('panel.index', (string) $response->headers()->get('Location'));
    }

    public function testLogoutWithoutLoggedInUserRedirectsToThePanel(): void
    {
        $users = $this->createStub(Users::class);
        $users->method('loggedIn')->willReturn(null);

        $response = $this->makeController(AuthenticationController::class, users: $users)->logout($this->createStub(Authenticator::class), $this->pendingLogin());

        $this->assertOutcome(['to' => 'panel.index'], $response);
    }

    public function testLogoutOfAUserThatIsNotLoggedInIsIgnored(): void
    {
        $authenticator = $this->createStub(Authenticator::class);
        $authenticator->method('logout')->willThrowException(new UserNotLoggedException('Not logged'));

        $response = $this->controller()->logout($authenticator, $this->pendingLogin());

        $this->assertOutcome(['to' => 'panel.index'], $response);
    }

    public function testLogoutDoesNotDispatchAnEventWhenTheUserIsNotLoggedIn(): void
    {
        $authenticator = $this->createStub(Authenticator::class);
        $authenticator->method('logout')->willThrowException(new UserNotLoggedException('Not logged'));
        $events = new EventDispatcher();
        $dispatched = 0;
        $events->on('panelLoggedOut', function () use (&$dispatched): void {
            ++$dispatched;
        });

        $this->controller(services: [EventDispatcher::class => $events])->logout($authenticator, $this->pendingLogin());

        $this->assertSame(0, $dispatched);
    }

    public function testLoginFormIsDisplayed(): void
    {
        $this->assertOutcome(['status' => 200, 'notices' => []], $this->login(method: 'GET'));
    }

    /**
     * @param array<string, mixed>  $system
     * @param array<string, object> $services
     */
    private function controller(?User $user = null, array $system = [], array $services = []): AuthenticationController
    {
        return $this->makeController(AuthenticationController::class, system: $system, services: $services, user: $user);
    }

    private function schemes(): Schemes
    {
        $schemes = App::instance()->getService(Schemes::class);

        if (!$schemes->has('forms.login')) {
            $schemes->loadFromPath(TestInstallation::systemPath() . '/panel/schemes');
        }

        return $schemes;
    }

    /**
     * @param array<string, string> $input
     * @param array<string, object> $services
     */
    private function login(array $input = [], string $method = 'POST', ?Authenticator $authenticator = null, ?User $user = null, bool $previousSession = false, array $services = []): Response
    {
        $controller = $this->makeController(
            AuthenticationController::class,
            input: $input,
            services: $services,
            user: $user,
            server: ['REQUEST_METHOD' => $method],
            previousSession: $previousSession,
        );

        $authenticator ??= $this->createStub(Authenticator::class);

        return $controller->login($this->schemes(), $authenticator, $this->pendingLogin());
    }

    private function pendingLogin(?User $user = null): PendingLogin
    {
        $this->assertInstanceOf(Request::class, $this->panelRequest);

        $users = $this->createStub(Users::class);
        $users->method('find')->willReturn($user);

        return new PendingLogin($this->panelRequest->session(), $users, 600);
    }

    private function user(): User
    {
        return App::instance()->getService(UserFactory::class)->make(['username' => 'admin', 'role' => 'admin']);
    }

    private function firstNotificationType(): ?string
    {
        $messages = $this->panelRequest?->session()->messages()->getAll() ?? [];

        return array_key_first($messages);
    }
}
