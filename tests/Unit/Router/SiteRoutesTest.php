<?php

namespace Formwork\Tests\Unit\Router;

use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Events\EventDispatcher;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Http\Response;
use Formwork\Http\Session\CsrfToken;
use Formwork\Languages\Languages;
use Formwork\Router\Router;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\TestInstallation;
use Formwork\Tests\Unit\Authentication\Fixtures\InMemorySessionFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

#[CoversClass(Router::class)]
final class SiteRoutesTest extends TestCase
{
    #[DataProvider('requestsWithoutRedirectProvider')]
    public function testLanguageIsRemovedFromTheRouteOfEveryRequest(string $method, ?string $requestedWith): void
    {
        $response = $this->dispatch('/it/contact/', $method, $requestedWith, requested: 'it');

        $this->assertSame("{$method} /contact/", $response->content());
    }

    #[DataProvider('requestsWithoutRedirectProvider')]
    public function testOnlyVisitsAreRedirectedToThePreferredLanguage(string $method, ?string $requestedWith): void
    {
        $this->assertSame("{$method} /contact/", $this->dispatch('/contact/', $method, $requestedWith, preferred: 'it')->content());

        $redirectResponse = $this->dispatch('/contact/', 'GET', preferred: 'it');
        $this->assertInstanceOf(RedirectResponse::class, $redirectResponse);
        $this->assertSame('/it/contact/', $redirectResponse->headers()->get('Location'));
    }

    public function testRedirectsToThePreferredLanguageKeepTheQuery(): void
    {
        $response = $this->dispatch('/contact/?from=https%3A%2F%2Fexample.org%2F&tags[]=a', 'GET', preferred: 'it');

        $this->assertSame('/it/contact/?from=https%3A%2F%2Fexample.org%2F&tags[]=a', $response->headers()->get('Location'));
    }

    public function testFilesAreNotRedirectedToThePreferredLanguage(): void
    {
        $this->assertSame('GET /contact/map.svg/', $this->dispatch('/contact/map.svg', 'GET', preferred: 'it')->content());
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function requestsWithoutRedirectProvider(): iterable
    {
        yield 'form' => ['POST', null];
        yield 'form sent by a script' => ['POST', 'XMLHttpRequest'];
        yield 'script' => ['GET', 'XMLHttpRequest'];
        yield 'other method' => ['PUT', null];
    }

    /**
     * Dispatch a request with a valid CSRF token to a route which responds with what it has received
     */
    private function dispatch(string $uri, string $method, ?string $requestedWith = null, ?string $requested = null, ?string $preferred = null): Response
    {
        $request = new Request(['csrf-token' => 'token'], server: [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI'    => $uri,
            'SCRIPT_NAME'    => '/index.php',
            'SERVER_NAME'    => 'example.test',
            ...($requestedWith !== null ? ['HTTP_X_REQUESTED_WITH' => $requestedWith] : []),
        ]);

        $session = new InMemorySessionFixture();
        new ReflectionProperty(Request::class, 'session')->setValue($request, $session);
        $csrfToken = new CsrfToken($request);
        $session->set('_formwork_csrf_tokens.site', 'token');

        $container = new Container();
        $router = new Router($container, $request, new EventDispatcher());

        $container->define(Request::class, $request);
        $container->define(Router::class, $router);
        $container->define(CsrfToken::class, $csrfToken);
        $container->define(ErrorsControllerInterface::class, $this->createStub(ErrorsControllerInterface::class));
        $container->define(Languages::class, new Languages([
            'available' => ['en', 'it'],
            'default'   => 'en',
            'requested' => $requested,
            'preferred' => $preferred,
        ]));

        $router->addRoute('contact', '/contact/')
            ->action(static fn(): Response => new Response("{$method} {$router->requestPath()}"))
            ->methods('GET', 'POST', 'PUT')
            ->types('HTTP', 'XHR');

        $router->addRoute('contact.file', '/contact/map.svg/')
            ->action(static fn(): Response => new Response("{$method} {$router->requestPath()}"));

        $router->loadFromFile(TestInstallation::systemPath() . '/config/routes/routes.php');

        // The cache of the pages is not needed
        $router->filters()->remove('cache');

        return $router->dispatch();
    }
}
