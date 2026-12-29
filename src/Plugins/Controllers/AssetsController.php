<?php

namespace Formwork\Plugins\Controllers;

use Formwork\Controllers\AbstractController;
use Formwork\Controllers\PageController;
use Formwork\Http\FileResponse;
use Formwork\Http\Response;
use Formwork\Plugins\Plugin;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;

/**
 * Responds with the asset files of plugins
 *
 * @since 2.3.0
 */
final class AssetsController extends AbstractController
{
    public function __construct(
        private readonly Container $container,
        private readonly Plugin $plugin,
    ) {
        $this->container->call(parent::__construct(...));
    }

    /**
     * AssetsController@asset action
     */
    public function asset(RouteParams $routeParams): Response
    {
        $assetsPath = FileSystem::joinPaths($this->plugin->path(), 'assets');
        $path = FileSystem::joinPaths($assetsPath, $routeParams->get('type'), $routeParams->get('file'));

        if (Path::isRelativeTo($path, $assetsPath) && FileSystem::isFile($path, assertExists: false)) {
            $headers = ($this->request->query()->has('v'))
                ? ['Cache-Control' => 'private, max-age=31536000, immutable']
                : [];
            return new FileResponse($path, headers: $headers, autoEtag: true, autoLastModified: true);
        }

        return $this->forward(PageController::class, 'error');
    }
}
