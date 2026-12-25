<?php

namespace Formwork\Tests\Unit\Panel;

use Formwork\Cms\App;
use Formwork\Panel\PendingLogin;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use Formwork\Tests\UsesApplication;
use Formwork\Users\User;
use Formwork\Users\UserFactory;
use Formwork\Users\Users;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PendingLogin::class)]
#[UsesApplication]
final class PendingLoginTest extends TestCase
{
    private InMemorySessionFixture $session;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = new InMemorySessionFixture();
        $this->user = App::instance()->getService(UserFactory::class)->make(['username' => 'admin', 'role' => 'admin']);
    }

    public function testThereIsNoPendingLoginInitially(): void
    {
        $pendingLogin = $this->pendingLogin();

        $this->assertNull($pendingLogin->user());
        $this->assertNull($pendingLogin->step());
    }

    public function testStartingAPendingLoginRegeneratesTheSession(): void
    {
        $this->pendingLogin()->start($this->user, ['panel.first']);

        $this->assertSame(1, $this->session->regenerations);
    }

    public function testStepsAreCompletedInOrder(): void
    {
        $pendingLogin = $this->pendingLogin();
        $pendingLogin->start($this->user, ['panel.first', 'panel.second']);

        $this->assertSame($this->user, $pendingLogin->user());
        $this->assertSame('panel.first', $pendingLogin->step());

        $pendingLogin->completeStep('panel.second');
        $this->assertSame('panel.first', $pendingLogin->step());

        $pendingLogin->completeStep('panel.first');
        $this->assertSame('panel.second', $pendingLogin->step());

        $pendingLogin->completeStep('panel.second');
        $this->assertNull($pendingLogin->step());
        $this->assertSame($this->user, $pendingLogin->user());
    }

    public function testExpiredPendingLoginsAreDiscarded(): void
    {
        $pendingLogin = $this->pendingLogin();
        $pendingLogin->start($this->user, ['panel.first']);
        $this->session->values[PendingLogin::SESSION_PENDING_LOGIN_KEY]['expires'] = time() - 1;

        $this->assertNull($pendingLogin->user());
        $this->assertFalse($this->session->has(PendingLogin::SESSION_PENDING_LOGIN_KEY));
    }

    public function testPendingLoginsExpireAfterTheGivenDuration(): void
    {
        $before = time();
        $this->pendingLogin(60)->start($this->user, ['panel.first']);

        $expires = $this->session->values[PendingLogin::SESSION_PENDING_LOGIN_KEY]['expires'];
        $this->assertGreaterThanOrEqual($before + 60, $expires);
        $this->assertLessThanOrEqual(time() + 60, $expires);
    }

    public function testCompletingTheLoginReturnsItsUser(): void
    {
        $pendingLogin = $this->pendingLogin();
        $pendingLogin->start($this->user, ['panel.first']);
        $pendingLogin->completeStep('panel.first');

        $this->assertSame($this->user, $pendingLogin->complete());
        $this->assertFalse($this->session->has(PendingLogin::SESSION_PENDING_LOGIN_KEY));
    }

    public function testLoginsWithStepsToCompleteCannotBeCompleted(): void
    {
        $pendingLogin = $this->pendingLogin();
        $pendingLogin->start($this->user, ['panel.first']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Cannot complete a login with steps to complete');

        $pendingLogin->complete();
    }

    public function testLoginsCannotBeCompletedWithoutAPendingLogin(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Cannot complete a login without a pending login');

        $this->pendingLogin()->complete();
    }

    public function testPendingLoginsCanBeCancelled(): void
    {
        $pendingLogin = $this->pendingLogin();
        $pendingLogin->start($this->user, ['panel.first']);

        $pendingLogin->cancel();

        $this->assertNull($pendingLogin->user());
    }

    private function pendingLogin(int $duration = 600): PendingLogin
    {
        $users = $this->createStub(Users::class);
        $users->method('get')->willReturnCallback(fn(string $username): mixed => $username === 'admin' ? $this->user : null);

        return new PendingLogin($this->session, $users, $duration);
    }
}
