<?php

namespace Formwork\Tests\Unit\Plugins\Events;

use Formwork\Plugins\Events\PluginDisabledEvent;
use Formwork\Plugins\Events\PluginEnabledEvent;
use Formwork\Plugins\Events\PluginOptionsSavedEvent;
use Formwork\Plugins\Plugin;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PluginDisabledEvent::class)]
#[CoversClass(PluginEnabledEvent::class)]
#[CoversClass(PluginOptionsSavedEvent::class)]
final class PluginEventsTest extends TestCase
{
    public function testEnabledAndDisabledEventsExposeThePlugin(): void
    {
        $plugin = $this->createStub(Plugin::class);

        foreach (['pluginEnabled' => new PluginEnabledEvent($plugin), 'pluginDisabled' => new PluginDisabledEvent($plugin)] as $name => $event) {
            $this->assertSame($name, $event->name());
            $this->assertSame($plugin, $event->plugin());
        }
    }

    public function testOptionsSavedEventExposesThePluginAndItsOptions(): void
    {
        $plugin = $this->createStub(Plugin::class);

        $event = new PluginOptionsSavedEvent($plugin, ['key' => 'value']);

        $this->assertSame('pluginOptionsSaved', $event->name());
        $this->assertSame($plugin, $event->plugin());
        $this->assertSame(['key' => 'value'], $event->options());
    }
}
