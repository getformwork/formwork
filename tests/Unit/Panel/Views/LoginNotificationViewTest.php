<?php

namespace Formwork\Tests\Unit\Panel\Views;

use DOMDocument;
use DOMXPath;
use Formwork\Cms\App;
use Formwork\Http\Session\MessageType;
use Formwork\Panel\Notifications\Notification;
use Formwork\Panel\Notifications\NotificationCollection;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\View\View;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Renders the notification of the login page
 */
#[CoversNothing]
final class LoginNotificationViewTest extends TestCase
{
    #[DataProvider('notificationProvider')]
    public function testOnlyTheFirstNotificationIsRenderedByType(MessageType $type, string $class): void
    {
        $xPath = $this->render(new NotificationCollection([new Notification('<foo>', $type), new Notification('bar')]));

        $this->assertSame($class, $xPath->evaluate('string(//div/@class)'));
        $this->assertSame(' <foo>', $xPath->evaluate('string(//div)'));
        $this->assertEqualsWithDelta(1.0, $xPath->evaluate('count(//div)'), PHP_FLOAT_EPSILON);
    }

    /**
     * @return iterable<string, array{MessageType, string}>
     */
    public static function notificationProvider(): iterable
    {
        yield 'error' => [MessageType::Error, 'login-notification-danger'];
        yield 'warning' => [MessageType::Warning, 'login-notification-warning'];
        yield 'success' => [MessageType::Success, 'login-notification-success'];
        yield 'info' => [MessageType::Info, 'login-notification-info'];
    }

    public function testNothingIsRenderedWithoutNotifications(): void
    {
        $this->assertEqualsWithDelta(0.0, $this->render(new NotificationCollection())->evaluate('count(//div)'), PHP_FLOAT_EPSILON);
    }

    /**
     * Render the notification partial of the login page with the given notifications
     */
    private function render(NotificationCollection $notificationCollection): DOMXPath
    {
        $panel = new class ($notificationCollection) {
            public function __construct(private NotificationCollection $notificationCollection) {}

            public function notifications(): NotificationCollection
            {
                return $this->notificationCollection;
            }
        };

        $app = App::instance();

        $view = new View('@panel._login.notification', ['panel' => $panel], ['panel' => TestInstallation::rootPath() . '/panel/views'], [
            ...(require TestInstallation::systemPath() . '/config/views/methods.php')($app),
            'icon' => static fn(string $icon): string => '',
        ]);

        $domDocument = new DOMDocument();
        $domDocument->loadHTML('<!DOCTYPE html><html><body>' . $view->render() . '</body></html>', LIBXML_NOERROR);

        return new DOMXPath($domDocument);
    }
}
