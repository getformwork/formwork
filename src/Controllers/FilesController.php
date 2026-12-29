<?php

namespace Formwork\Controllers;

use Formwork\Http\FileResponse;
use Formwork\Http\Response;
use Formwork\Router\RouteParams;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Path;

/**
 * Responds with the files uploaded to pages, users and site
 */
final class FilesController extends AbstractController
{
    /**
     * FilesController@file action
     */
    public function file(RouteParams $routeParams): Response
    {
        $filesPath = $this->config->getString('system.files.paths.site');
        $path = FileSystem::joinPaths($filesPath, $routeParams->get('name'));

        if (
            Path::isRelativeTo($path, $filesPath)
            && FileSystem::isFile($path, assertExists: false)
            && !str_ends_with($path, $this->config->getString('system.files.metadataExtension'))
        ) {
            return new FileResponse($path, autoEtag: true, autoLastModified: true);
        }

        return $this->forward(PageController::class, 'error');
    }
}
