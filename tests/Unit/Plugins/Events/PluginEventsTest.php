<?php

namespace Formwork\Tests\Unit\Plugins\Events;

use Formwork\Plugins\Events\PluginConfigSavedEvent;
use Formwork\Plugins\Events\PluginDisabledEvent;
use Formwork\Plugins\Events\PluginEnabledEvent;
use Formwork\Plugins\Plugin;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PluginDisabledEvent::class)]
#[CoversClass(PluginEnabledEvent::class)]
#[CoversClass(PluginConfigSavedEvent::class)]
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

    public function testConfigSavedEventExposesThePluginAndItsConfig(): void
    {
        $plugin = $this->createStub(Plugin::class);

        $event = new PluginConfigSavedEvent($plugin, ['key' => 'value']);

        $this->assertSame('pluginConfigSaved', $event->name());
        $this->assertSame($plugin, $event->plugin());
        $this->assertSame(['key' => 'value'], $event->config());
    }
}
