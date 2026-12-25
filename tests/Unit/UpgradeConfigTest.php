<?php

namespace Formwork\Tests\Unit;

use Formwork\Tests\TestCase;
use Formwork\Utils\FileSystem;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The Rector config used to update templates and plugins must follow the actual names of the classes
 */
#[CoversNothing]
final class UpgradeConfigTest extends TestCase
{
    public function testRenamedClassesExistOnlyWithTheirNewName(): void
    {
        $config = FileSystem::read(dirname(__DIR__, 2) . '/formwork/rector/3.0.php');

        preg_match_all("/'(Formwork\\\\[^']+)' *=> '(Formwork\\\\[^']+)'/", $config, $matches, PREG_SET_ORDER);

        $this->assertNotEmpty($matches);

        foreach ($matches as [, $old, $new]) {
            $this->assertFalse($this->isDefined($old), "{$old} should not exist anymore");
            $this->assertTrue($this->isDefined($new), "{$new} should exist");
        }
    }

    private function isDefined(string $name): bool
    {
        return class_exists($name) || interface_exists($name) || trait_exists($name);
    }
}
