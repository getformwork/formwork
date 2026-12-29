<?php

namespace Formwork\Controllers;

use Formwork\Http\FileResponse;
use Formwork\Http\Response;
use Formwork\Router\RouteParams;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;

/**
 * Responds with the processed images and the asset files of the templates
 */
final class AssetsController extends AbstractController
{
    /**
     * AssetsController@asset action
     */
    public function asset(RouteParams $routeParams): Response
    {
        $imagesPath = $this->config->getString('system.images.processPath');
        $path = FileSystem::joinPaths($imagesPath, $routeParams->get('id'), $routeParams->get('name'));

        if (Path::isRelativeTo($path, $imagesPath) && FileSystem::isFile($path, assertExists: false)) {
            return new FileResponse($path, headers: ['Cache-Control' => 'private, max-age=31536000, immutable'], autoEtag: true, autoLastModified: true);
        }

        return $this->forward(PageController::class, 'error');
    }

    /**
     * AssetsController@template action
     */
    public function template(RouteParams $routeParams): Response
    {
        $templatesPath = $this->config->getString('system.templates.path');
        $path = FileSystem::joinPaths($templatesPath, 'assets', Path::resolve($routeParams->get('file'), '/', DIRECTORY_SEPARATOR));

        if (Path::isRelativeTo($path, $templatesPath) && FileSystem::isFile($path, assertExists: false)) {
            $headers = $this->request->query()->has('v')
                ? ['Cache-Control' => 'private, max-age=31536000, immutable']
                : [];
            return new FileResponse($path, headers: $headers, autoEtag: true, autoLastModified: true);
        }

        return $this->forward(PageController::class, 'error');
    }
}
