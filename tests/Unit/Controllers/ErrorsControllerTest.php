<?php

namespace Formwork\Tests\Unit\Controllers;

use Formwork\App;
use Formwork\Controllers\ErrorsController;
use Formwork\Http\JsonResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use Formwork\Tests\UsesTempDirectory;
use Formwork\Utils\FileSystem;
use Formwork\View\ViewFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

#[CoversClass(ErrorsController::class)]
#[CoversClass(Response::class)]
#[UsesApplication]
#[UsesTempDirectory]
final class ErrorsControllerTest extends TestCase
{
    use BuildsControllers;

    private string|false $originalErrorLog;

    private string $errorLog;

    protected function setUp(): void
    {
        parent::setUp();

        // Error responses discard every active output buffer, including the one of PHPUnit
        $this->suspendOutputBuffering();

        $this->errorLog = TESTS_TMP_PATH . '/error.log';
        FileSystem::write($this->errorLog, '');
        $this->originalErrorLog = ini_get('error_log');
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->originalErrorLog === false ? '' : $this->originalErrorLog);
        $this->resumeOutputBuffering();
        parent::tearDown();
    }

    public function testNotFoundRendersTheErrorPage(): void
    {
        $response = $this->controller()->notFound();

        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertStringContainsString('Not Found', $response->content());
        $this->assertStringNotContainsString('something went wrong', $response->content());
    }

    public function testForbiddenHasItsStatus(): void
    {
        $this->assertSame(ResponseStatus::Forbidden, $this->controller()->forbidden()->status());
    }

    public function testInternalServerErrorResponse(): void
    {
        $response = $this->controller()->internalServerError(new RuntimeException('boom'));

        $this->assertSame(ResponseStatus::InternalServerError, $response->status());
    }

    public function testStatusIsTakenFromTheArgument(): void
    {
        $this->assertSame(ResponseStatus::ServiceUnavailable, $this->controller()->error(ResponseStatus::ServiceUnavailable)->status());
    }

    public function testErrorDetailsAreNotRevealedToRemoteVisitors(): void
    {
        $runtimeException = new RuntimeException('database password is hunter2');

        $response = $this->controller(debug: false)->internalServerError($runtimeException);

        $this->assertStringNotContainsString('hunter2', $response->content());
        $this->assertStringNotContainsString(__FILE__, $response->content());
        $this->assertStringNotContainsString('RuntimeException', $response->content());
    }

    public function testErrorDetailsAreNotRevealedInJsonToRemoteVisitors(): void
    {
        $response = $this->controller(debug: false, xhr: true)->internalServerError(new RuntimeException('database password is hunter2'));

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertStringNotContainsString('hunter2', $response->content());
    }

    public function testErrorDetailsAreShownInDebugMode(): void
    {
        $response = $this->controller(debug: true)->internalServerError(new RuntimeException('visible message'));

        $this->assertStringContainsString('visible message', $response->content());
    }

    public function testErrorDetailsAreShownToLocalhost(): void
    {
        $response = $this->controller(debug: false, ip: '127.0.0.1')->internalServerError(new RuntimeException('visible to localhost'));

        $this->assertStringContainsString('visible to localhost', $response->content());
    }

    public function testExceptionMessagesAreEscapedInTheDebugPage(): void
    {
        $response = $this->controller(debug: true)->internalServerError(new RuntimeException('<script>alert("xss")</script>'));

        $this->assertStringNotContainsString('<script>alert("xss")</script>', $response->content());
    }

    public function testAjaxRequestsReceiveJson(): void
    {
        $response = $this->controller(xhr: true)->notFound();

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(ResponseStatus::NotFound, $response->status());
        $this->assertSame('error', json_decode($response->content(), true)['status']);
    }

    public function testAjaxDebugResponsesIncludeTheExceptionMessage(): void
    {
        $response = $this->controller(debug: true, xhr: true)->internalServerError(new RuntimeException('visible message'));

        $this->assertStringContainsString('visible message', $response->content());
    }

    public function testThrowablesAreLogged(): void
    {
        $this->controller()->internalServerError(new RuntimeException('logged message'));

        $log = FileSystem::read($this->errorLog);
        $this->assertStringContainsString('Uncaught RuntimeException: logged message', $log);
    }

    public function testNothingIsLoggedWithoutAThrowable(): void
    {
        $this->controller()->notFound();

        $this->assertSame('', FileSystem::read($this->errorLog));
    }

    public function testPendingOutputIsDiscarded(): void
    {
        ob_start();
        echo 'partial output that must not be sent';
        ob_start();
        echo 'more output';

        $this->controller()->notFound();

        $this->assertSame(0, ob_get_level());
    }

    private function controller(bool $debug = false, bool $xhr = false, string $ip = '203.0.113.7'): ErrorsController
    {
        // PHPUnit points the error log to its own file while a test runs, so the redirection must happen inside the test
        ini_set('error_log', $this->errorLog);

        return $this->makeController(
            ErrorsController::class,
            ['debug' => ['enabled' => $debug]],
            server: ['REMOTE_ADDR' => $ip] + ($xhr ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : []),
            services: [ViewFactory::class => App::instance()->getService(ViewFactory::class)],
        );
    }
}
