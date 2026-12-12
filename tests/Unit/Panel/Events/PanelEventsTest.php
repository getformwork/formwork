<?php

namespace Formwork\Tests\Unit\Panel\Events;

use Formwork\Http\Request;
use Formwork\Panel\Actions\ActionItemCollection;
use Formwork\Panel\Events\PanelActionsLoadedEvent;
use Formwork\Panel\Events\PanelBeforeLoginEvent;
use Formwork\Panel\Events\PanelLoggedInEvent;
use Formwork\Panel\Events\PanelLoggedOutEvent;
use Formwork\Panel\Events\PanelLoginFailedEvent;
use Formwork\Panel\Events\PanelNavigationLoadedEvent;
use Formwork\Panel\Events\PanelOptionsSavedEvent;
use Formwork\Panel\Events\PanelSectionsLoadedEvent;
use Formwork\Panel\Navigation\NavigationItem;
use Formwork\Panel\Navigation\NavigationItemCollection;
use Formwork\Panel\Sections\PanelSection;
use Formwork\Panel\Sections\PanelSectionCollection;
use Formwork\Tests\TestCase;
use Formwork\Translations\Translation;
use Formwork\Users\User;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PanelActionsLoadedEvent::class)]
#[CoversClass(PanelBeforeLoginEvent::class)]
#[CoversClass(PanelLoggedInEvent::class)]
#[CoversClass(PanelLoggedOutEvent::class)]
#[CoversClass(PanelLoginFailedEvent::class)]
#[CoversClass(PanelNavigationLoadedEvent::class)]
#[CoversClass(PanelOptionsSavedEvent::class)]
#[CoversClass(PanelSectionsLoadedEvent::class)]
final class PanelEventsTest extends TestCase
{
    public function testBeforeLoginEventExposesUserAndRequestAndNoSteps(): void
    {
        $user = $this->createStub(User::class);
        $request = new Request();

        $event = new PanelBeforeLoginEvent($user, $request);

        $this->assertSame('panelBeforeLogin', $event->name());
        $this->assertSame($user, $event->user());
        $this->assertSame($request, $event->request());
        $this->assertSame([], $event->steps());
    }

    public function testListenersCanAddLoginStepsOnce(): void
    {
        $event = new PanelBeforeLoginEvent($this->createStub(User::class), new Request());

        $event->addStep('panel.first');
        $event->addStep('panel.second');
        $event->addStep('panel.first');

        $this->assertSame(['panel.first', 'panel.second'], $event->steps());
    }

    public function testLoggedInEventExposesUserAndRequest(): void
    {
        $user = $this->createStub(User::class);
        $request = new Request();

        $event = new PanelLoggedInEvent($user, $request);

        $this->assertSame('panelLoggedIn', $event->name());
        $this->assertSame($user, $event->user());
        $this->assertSame($request, $event->request());
        $this->assertFalse($event->isPropagationStopped());
    }

    public function testLoggedOutEventExposesUser(): void
    {
        $user = $this->createStub(User::class);

        $event = new PanelLoggedOutEvent($user);

        $this->assertSame('panelLoggedOut', $event->name());
        $this->assertSame($user, $event->user());
        $this->assertSame(['user' => $user], $event->data());
    }

    public function testLoginFailedEventExposesLoginAndRequest(): void
    {
        $request = new Request();

        $event = new PanelLoginFailedEvent('user', $request);

        $this->assertSame('panelLoginFailed', $event->name());
        $this->assertSame('user', $event->login());
        $this->assertSame($request, $event->request());
    }

    public function testOptionsSavedEventExposesTypeAndOptions(): void
    {
        $event = new PanelOptionsSavedEvent('site', ['title' => 'Title']);

        $this->assertSame('panelOptionsSaved', $event->name());
        $this->assertSame('site', $event->type());
        $this->assertSame(['title' => 'Title'], $event->options());
    }

    public function testNavigationLoadedEventExposesNavigationAndTranslation(): void
    {
        $navigation = new NavigationItemCollection();
        $translation = new Translation('en', []);

        $event = new PanelNavigationLoadedEvent($navigation, $translation);

        $this->assertSame('panelNavigationLoaded', $event->name());
        $this->assertSame($navigation, $event->navigation());
        $this->assertSame($translation, $event->translation());
    }

    public function testListenersCanModifyTheNavigationInPlace(): void
    {
        $navigation = new NavigationItemCollection();
        $event = new PanelNavigationLoadedEvent($navigation, new Translation('en', []));

        $event->navigation()->set('custom', NavigationItem::fromArray(['id' => 'custom', 'label' => 'Custom', 'uri' => '/custom/']));

        $this->assertTrue($navigation->has('custom'));
    }

    public function testSectionsLoadedEventExposesGroupSectionsAndTranslation(): void
    {
        $sections = new PanelSectionCollection();
        $translation = new Translation('en', []);

        $event = new PanelSectionsLoadedEvent('foo.bar', $sections, $translation);

        $this->assertSame('panelSectionsLoaded', $event->name());
        $this->assertSame('foo.bar', $event->group());
        $this->assertSame($sections, $event->sections());
        $this->assertSame($translation, $event->translation());
    }

    public function testListenersCanModifyTheSectionsInPlace(): void
    {
        $sections = PanelSectionCollection::fromArray(['first' => ['view' => '@panel.first']]);
        $event = new PanelSectionsLoadedEvent('foo.bar', $sections, new Translation('en', []));

        $event->sections()->set('second', PanelSection::fromArray(['id' => 'second', 'view' => '@panel.second']));
        $event->sections()->remove('first');

        $this->assertSame(['second'], $sections->keys());
    }

    public function testActionsLoadedEventExposesGroupActionsAndTranslation(): void
    {
        $actions = new ActionItemCollection();
        $translation = new Translation('en', []);

        $event = new PanelActionsLoadedEvent('foo.bar', $actions, $translation);

        $this->assertSame('panelActionsLoaded', $event->name());
        $this->assertSame('foo.bar', $event->group());
        $this->assertSame($actions, $event->actions());
        $this->assertSame($translation, $event->translation());
    }
}
