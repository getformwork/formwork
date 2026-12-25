<?php

namespace Formwork\Tests\Unit\Panel\Controllers;

use Formwork\Http\ResponseStatus;
use Formwork\Panel\Controllers\DashboardController;
use Formwork\Panel\Modals\Modal;
use Formwork\Panel\Modals\Modals;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Panel\BuildsPanelControllers;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DashboardController::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class DashboardControllerTest extends TestCase
{
    use BuildsPanelControllers;

    protected function tearDown(): void
    {
        $this->closePanelSession();
        parent::tearDown();
    }

    public function testDashboardIsDisplayedWithTheLastModifiedPages(): void
    {
        $modal = $this->createMock(Modal::class);
        $modal->expects($this->once())->method('setFieldsModel');

        $modals = $this->createStub(Modals::class);
        $modals->method('get')->willReturn($modal);

        $controller = $this->makeController(DashboardController::class, services: [Modals::class => $modals], user: $this->stubUser(['panel.dashboard' => true]));

        $this->assertSame(ResponseStatus::OK, $controller->index()->status());
    }
}
