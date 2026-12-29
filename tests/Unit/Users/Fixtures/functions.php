<?php

namespace Formwork\Users;

use Formwork\Tests\Unit\Users\Fixtures\NativeFunctionsFixture;

/**
 * @param array<string, mixed> $options
 */
function password_hash(string $password, string $algo, array $options = []): string
{
    return NativeFunctionsFixture::password_hash($password, $algo, $options);
}
