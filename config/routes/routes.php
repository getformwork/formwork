<?php

use Formwork\Controllers\ErrorsControllerInterface;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Request;
use Formwork\Http\ResponseStatus;
use Formwork\Http\Session\CsrfToken;
use Formwork\Languages\Languages;
use Formwork\Pages\PagesCache;
use Formwork\Router\Router;
use Formwork\Site;
use Formwork\Utils\Arr;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;

return [
    'routes' => [
        'index' => [
            'path'    => '/',
            'action'  => 'Formwork\Controllers\PageController@load',
            'methods' => ['GET', 'POST'],
        ],
        'index.pagination' => [
            'path'   => '/page/{paginationPage:number}/',
            'action' => 'Formwork\Controllers\PageController@load',
        ],
        'assets' => [
            'path'  => '/assets/{type}/{id}/{name}/',
            'where' => [
                'type' => ['images'],
            ],
            'action' => 'Formwork\Controllers\AssetsController@asset',
        ],
        'assets.template' => [
            'path'   => '/site/templates/assets/{file:all}/',
            'action' => 'Formwork\Controllers\AssetsController@template',
        ],
        'files' => [
            'path'   => '/files/{name}/',
            'action' => 'Formwork\Controllers\FilesController@file',
        ],
        'taxonomy.pagination' => [
            'path'  => '/{page:all}/{taxonomy}/{taxonomyTerm:slug}/page/{paginationPage:number}/',
            'where' => [
                'taxonomy' => fn($value, Site $site) => in_array($value, Arr::from($site->get('taxonomies')), true),
            ],
            'action' => 'Formwork\Controllers\PageController@load',
        ],
        'taxonomy' => [
            'path'  => '/{page:all}/{taxonomy}/{taxonomyTerm:slug}/',
            'where' => [
                'taxonomy' => fn($value, Site $site) => in_array($value, Arr::from($site->get('taxonomies')), true),
            ],
            'action' => 'Formwork\Controllers\PageController@load',
        ],
        'page.pagination' => [
            'path'   => '/{page:all}/page/{paginationPage:number}/',
            'action' => 'Formwork\Controllers\PageController@load',
        ],
        'page' => [
            'path'    => '/{page:all}/',
            'action'  => 'Formwork\Controllers\PageController@load',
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
                    // @phpstan-ignore method.internal
                    $router->setRequest(Str::removeStart($router->request(), '/' . $requested));
                } elseif (($preferred = $languages->preferred()) !== null) {
                    return new RedirectResponse($request->root() . $preferred . $router->request());
                }
            },
        ],

        // The language must already be known, as it is part of the cache keys
        'cache' => [
            'action'  => static fn(PagesCache $pagesCache) => $pagesCache->get(),
            'methods' => ['GET', 'HEAD'],
        ],
    ],
];
