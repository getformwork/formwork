<?php

use Formwork\Controllers\AssetsController;
use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Controllers\FilesController;
use Formwork\Controllers\PageController;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Http\RequestMethod;
use Formwork\Http\RequestType;
use Formwork\Http\ResponseStatus;
use Formwork\Http\Session\CsrfToken;
use Formwork\Languages\Languages;
use Formwork\Pages\PageResponseCache;
use Formwork\Router\Router;
use Formwork\Site;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Uri;

return [
    'routes' => [
        'index' => [
            'path'    => '/',
            'action'  => PageController::class . '@load',
            'methods' => ['GET', 'POST'],
        ],
        'index.pagination' => [
            'path'   => '/page/{paginationPage:number}/',
            'action' => PageController::class . '@load',
        ],
        'assets' => [
            'path'  => '/assets/{type}/{id}/{name}/',
            'where' => [
                'type' => ['images'],
            ],
            'action' => AssetsController::class . '@asset',
        ],
        'assets.template' => [
            'path'   => '/site/templates/assets/{file:all}/',
            'action' => AssetsController::class . '@template',
        ],
        'files' => [
            'path'   => '/files/{name}/',
            'action' => FilesController::class . '@file',
        ],
        'taxonomy.pagination' => [
            'path'  => '/{page:all}/{taxonomy}/{taxonomyTerm:slug}/page/{paginationPage:number}/',
            'where' => [
                'taxonomy' => fn($value, Site $site) => in_array($value, Arr::from($site->get('taxonomies')), true),
            ],
            'action' => PageController::class . '@load',
        ],
        'taxonomy' => [
            'path'  => '/{page:all}/{taxonomy}/{taxonomyTerm:slug}/',
            'where' => [
                'taxonomy' => fn($value, Site $site) => in_array($value, Arr::from($site->get('taxonomies')), true),
            ],
            'action' => PageController::class . '@load',
        ],
        'page.pagination' => [
            'path'   => '/{page:all}/page/{paginationPage:number}/',
            'action' => PageController::class . '@load',
        ],
        'page' => [
            'path'    => '/{page:all}/',
            'action'  => PageController::class . '@load',
            'methods' => ['GET', 'POST'],
        ],
    ],

    'filters' => [
        'request.validateSize' => [
            'action' => static function (Request $request, ErrorsControllerInterface $errorsController) {
                // Validate HTTP request Content-Length according to `post_max_size` directive
                if ($request->contentLength() !== null) {
                    $maxSize = FileSystem::shorthandToBytes(ini_get('post_max_size') ?: '0');

                    if ($request->contentLength() > $maxSize && $maxSize > 0) {
                        return $errorsController->error(ResponseStatus::PayloadTooLarge);
                    }
                }
            },
            'methods' => ['POST'],
            'types'   => ['HTTP', 'XHR'],
        ],

        'request.validateCsrf' => [
            'action' => static function (Request $request, CsrfToken $csrfToken, ErrorsControllerInterface $errorsController) {
                $tokenName = (string) $request->input()->get('csrf-token-name', 'site');
                $token = (string) $request->input()->get('csrf-token');

                if (!($csrfToken->validate($tokenName, $token))) {
                    $csrfToken->destroy($tokenName);
                    return $errorsController->error(ResponseStatus::Forbidden);
                }
            },
            'methods' => ['POST'],
            'types'   => ['HTTP', 'XHR'],
        ],

        'language' => [
            'action' => function (Request $request, Router $router, Languages $languages) {
                if (!$languages->hasMultiple()) {
                    return;
                }
                if (($requested = $languages->requested()) !== null) {
                    $router->setRequestPath(substr($router->requestPath(), strlen("/{$requested}")));
                } elseif (
                    ($preferred = $languages->preferred()) !== null
                    // Only visits are redirected, as the data sent with other requests would be lost
                    && in_array($request->method(), [RequestMethod::GET, RequestMethod::HEAD], true)
                    && $request->type() === RequestType::Http
                    // Files and assets are the same in all the languages
                    && FileSystem::extension($router->requestPath()) === ''
                ) {
                    return new RedirectResponse(Uri::make(['query' => Uri::query($request->uri())], $request->root() . $preferred . $router->requestPath()));
                }
            },
            'methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
            'types'   => ['HTTP', 'XHR'],
        ],

        // The language must already be known, as it is part of the cache keys
        'cache' => [
            'action'  => static fn(PageResponseCache $pageResponseCache) => $pageResponseCache->get(),
            'methods' => ['GET', 'HEAD'],
        ],
    ],
];
