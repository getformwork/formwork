<?php

namespace Formwork\Tests\Unit\Users;

use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Users\UserPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(UserPolicy::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class UserPolicyTest extends TestCase
{
    use BuildsUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpUsers();
    }

    #[DataProvider('ruleProvider')]
    public function testUsersCanManageOnlyAllowedAccounts(string $role, string $by, string $username, bool $canDelete, bool $canEdit, bool $canChangePassword, bool $canChangeRole): void
    {
        $by = $this->makeUser(['username' => $by, 'role' => $role]);
        $user = $this->makeUser(['username' => $username, 'role' => 'editor']);
        $userPolicy = new UserPolicy();

        $this->assertSame($canDelete, $userPolicy->canDelete($user, by: $by), 'canDelete');
        $this->assertSame($canEdit, $userPolicy->canEdit($user, by: $by), 'canEdit');
        $this->assertSame($canChangePassword, $userPolicy->canChangePassword($user, by: $by), 'canChangePassword');
        $this->assertSame($canChangeRole, $userPolicy->canChangeRole($user, by: $by), 'canChangeRole');
    }

    /**
     * @return iterable<string, array{string, string, string, bool, bool, bool, bool}>
     */
    public static function ruleProvider(): iterable
    {
        yield 'administrator on another user' => ['admin', 'user', 'another-user', true, true, false, true];
        yield 'administrator on themselves' => ['admin', 'user', 'user', false, true, true, false];
        yield 'editor on another user' => ['editor', 'another-user', 'third-user', false, false, false, false];
        yield 'editor on themselves' => ['editor', 'another-user', 'another-user', false, true, true, false];
    }
}
