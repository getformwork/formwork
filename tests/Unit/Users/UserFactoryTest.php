<?php

namespace Formwork\Tests\Unit\Users;

use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UserFactory::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class UserFactoryTest extends TestCase
{
    use BuildsUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsers();
    }

    public function testFactoryBuildsUsersWithTheGivenData(): void
    {
        $user = $this->userFactory()->make(['username' => 'user', 'fullname' => 'Test User']);

        $this->assertSame('user', $user->username());
        $this->assertSame('Test User', $user->fullname());
    }

    public function testFactoryBuildsEmptyUsers(): void
    {
        $user = $this->userFactory()->make([]);

        $this->assertNull($user->username());
        $this->assertSame('en', $user->language());
    }

    public function testEveryCallBuildsANewUser(): void
    {
        $factory = $this->userFactory();

        $this->assertNotSame($factory->make(['username' => 'user']), $factory->make(['username' => 'user']));
    }

    public function testUsersGetTheirRoleFromTheContainer(): void
    {
        $user = $this->userFactory()->make(['username' => 'user', 'role' => 'admin']);

        $this->assertSame('admin', $user->role()->id());
        $this->assertTrue($user->isAdmin());
    }
}
