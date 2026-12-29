<?php

namespace Formwork\Tests\Unit\Users\Fixtures;

use Formwork\Users\Attributes\Permission;

/**
 * Actions with and without a required permission
 */
final class PermissionActionsFixture
{
    #[Permission('panel.test')]
    public function restricted(): string
    {
        return 'restricted';
    }

    #[Permission('panel.content.{{type}}.edit')]
    public function restrictedByRoute(): string
    {
        return 'restricted';
    }

    public function open(): string
    {
        return 'open';
    }
}
