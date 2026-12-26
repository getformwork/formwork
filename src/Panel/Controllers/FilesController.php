<?php

namespace Formwork\Panel\Controllers;

use Formwork\Fields\Types\PageField;
use Formwork\Fields\Types\UploadField;
use Formwork\Files\Events\FileAfterDeleteEvent;
use Formwork\Files\Events\FileAfterRenameEvent;
use Formwork\Files\File;
use Formwork\Files\FileCollection;
use Formwork\Files\FileFactory;
use Formwork\Files\FileUploader;
use Formwork\Http\Files\UploadedFile;
use Formwork\Http\JsonResponse;
use Formwork\Http\RedirectResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Images\Image;
use Formwork\Pages\Page;
use Formwork\Pages\Pages;
use Formwork\Router\RouteParams;
use Formwork\Services\Container;
use Formwork\Site;
use Formwork\Translations\Exceptions\TranslatedException;
use Formwork\Users\Attributes\Permission;
use Formwork\Utils\Arr;
use Formwork\Utils\Date;
use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use InvalidArgumentException;
use UnexpectedValueException;

final class FilesController extends AbstractController
{
    public function __construct(
        private Container $container,
        private Pages $pages,
    ) {
        $this->container->call(parent::__construct(...));
    }

    /**
     * FilesController@index action
     */
    #[Permission('panel.files.index')]
    public function index(): Response
    {
        return new Response($this->view('@panel.files.index', [
            'title' => $this->translate('panel.files.files'),
            'files' => $this->getFiles(),
        ]));
    }

    /**
     * FilesController@list action
     */
    #[Permission('panel.files.list')]
    public function list(RouteParams $routeParams): JsonResponse|Response
    {
        $model = $this->getModel($routeParams);

        if ($model === null) {
            return $this->forward(ErrorsController::class, 'notFound');
        }

        $data = [];

        foreach ($model->files() as $file) {
            $data[] = [
                'filename'         => $file->name(),
                'uri'              => $file->uri(),
                'size'             => $file->size(),
                'lastModifiedTime' => Date::formatTimestamp(
                    $file->lastModifiedTime(),
                    $this->config->getString('system.date.datetimeFormat'),
                    $this->translations->getCurrent(),
                ),
                'type'      => $file->type(),
                'thumbnail' => $this->getThumbnailUri($file),
                'actions'   => $this->getActionsUri($file, $model),
            ];
        }

        return JsonResponse::success('', data: $data);
    }

    /**
     * FilesController@upload action
     */
    #[Permission('panel.files.upload')]
    public function upload(FileUploader $fileUploader): RedirectResponse
    {
        $form = $this->form('upload-file', $this->modal('uploadFile')->fields())
            ->processRequest($this->request, uploadFiles: false);

        $filesField = $form->fields()->get('files');

        if (!$filesField instanceof UploadField) {
            throw new UnexpectedValueException('Missing "files" field in upload file form');
        }

        if (!$form->isSubmitted() || !$form->isValid() || $filesField->isEmpty()) {
            // Files that PHP failed to upload are discarded by the field, so their error is reported here
            $failedFile = array_find($this->request->files()->getAll(), fn(UploadedFile $file) => !$file->isUploaded() && !$file->isEmpty());

            $message = $failedFile !== null
                ? $this->translate('upload.error', $this->translate($failedFile->getErrorTranslationString()))
                : $this->translate('panel.files.cannotUpload.invalidFields');

            $this->panel->notify($message, 'error');
            return $this->redirect($this->generateRoute('panel.files.index'));
        }

        $files = $filesField->isMultiple() ? $filesField->value() : [$filesField->value()];

        $parentField = $form->fields()->get('parent');

        if (!$parentField instanceof PageField) {
            throw new UnexpectedValueException('Missing "parent" field in upload file form');
        }

        $destination = $parentField->isEmpty()
            ? $this->config->getString('system.files.paths.site')
            : $parentField->toValue()?->contentPath();

        if ($destination === null) {
            throw new UnexpectedValueException('Missing destination path in upload file form');
        }

        try {
            foreach ($files as $file) {
                $fileUploader->upload(
                    $file,
                    $destination,
                    $filesField->filename(),
                    $filesField->acceptMimeTypes(),
                    $filesField->overwrite(),
                );
            }
            $this->panel->notify($this->translate('panel.files.uploaded'), 'success');
        } catch (TranslatedException $e) {
            $this->panel->notify($this->translate('upload.error', $this->translate($e->getLanguageString())), 'error');
        }

        // Touch content folder to invalidate cache
        FileSystem::touch($this->pages->path());

        return $this->redirect($this->generateRoute('panel.files.index'));
    }

    /**
     * FilesController@edit action
     */
    #[Permission('panel.files.edit')]
    public function edit(RouteParams $routeParams): Response
    {
        $model = $this->getModel($routeParams);

        $filename = $routeParams->get('filename');

        $files = $model?->files();

        $file = $files?->get($filename);

        if ($model === null || $files === null || $file === null) {
            $this->panel->notify($this->translate('panel.files.fileNotFound'), 'error');
            return $this->redirectToReferer();
        }

        $form = $this->form('file-metadata', $file->fields())
            ->processRequest($this->request, uploadFiles: false);

        if ($form->isSubmitted()) {
            if (!$form->isValid()) {
                $this->panel->notify($this->translate('panel.files.metadata.cannotUpdate.invalidFields'), 'error');
            } else {
                $file->setMultiple($form->data()->toArray());
                $file->save();
                $this->updateLastModifiedTime($model);
                $this->panel->notify($this->translate('panel.files.metadata.updated'), 'success');
                return $this->redirect($this->generateRoute('panel.files.edit', $routeParams->toArray()));
            }
        }

        return new Response($this->view('@panel.files.edit', [
            'title' => $file->name(),
            'model' => $model,
            'file'  => $file,
            ...$this->getPreviousAndNextFile($files, $file),
        ]), $form->getResponseStatus());
    }

    /**
     * FilesController@delete action
     */
    #[Permission('panel.files.delete')]
    public function delete(RouteParams $routeParams): JsonResponse|Response
    {
        $model = $this->getModel($routeParams);

        $file = $model?->files()?->get($routeParams->get('filename'));

        if ($model === null || $file === null) {
            if ($this->request->isXmlHttpRequest()) {
                return JsonResponse::error($this->translate('panel.files.cannotDelete.fileNotFound'), ResponseStatus::InternalServerError);
            }
            $this->panel->notify($this->translate('panel.files.cannotDelete.fileNotFound'), 'error');
            return $this->redirectToReferer();
        }

        FileSystem::delete($file->path());

        $metadataFile = $file->path() . $this->config->getString('system.files.metadataExtension');

        if (FileSystem::exists($metadataFile)) {
            FileSystem::delete($metadataFile);
        }

        $this->events->dispatch(new FileAfterDeleteEvent($file));

        $this->updateLastModifiedTime($model);

        if ($this->request->isXmlHttpRequest()) {
            return JsonResponse::success($this->translate('panel.files.deleted'));
        }
        $this->panel->notify($this->translate('panel.files.deleted'), 'success');
        return $this->redirect($this->generateRoute('panel.files.index'));
    }

    /**
     * FilesController@rename action
     */
    #[Permission('panel.files.rename')]
    public function rename(RouteParams $routeParams, FileFactory $fileFactory): JsonResponse|Response
    {
        $model = $this->getModel($routeParams);

        $modalName = $this->request->isXmlHttpRequest() ? 'renameFileItem' : 'renameFile';
        $form = $this->form('rename-file', $this->modal($modalName)->fields())
            ->processRequest($this->request);

        // The name must contain at least one valid character to be slugified
        if (!$form->isValid() || ($name = Str::slug(FileSystem::name($form->data()->get('filename')))) === '') {
            if ($this->request->isXmlHttpRequest()) {
                return JsonResponse::error($this->translate('panel.files.cannotRename.invalidFields'), ResponseStatus::BadRequest);
            }
            $this->panel->notify($this->translate('panel.files.cannotRename.invalidFields'), 'error');
            return $this->redirect($this->generateRoute('panel.files.index'));
        }

        $filename = $routeParams->get('filename');

        $file = $model?->files()->get($filename);

        if ($model === null || $file === null) {
            if ($this->request->isXmlHttpRequest()) {
                return JsonResponse::error($this->translate('panel.files.cannotRename.fileNotFound'), ResponseStatus::InternalServerError);
            }
            $this->panel->notify($this->translate('panel.files.cannotRename.fileNotFound'), 'error');
            return $this->redirect($this->generateRoute('panel.files.edit', $routeParams->toArray()));
        }

        $extension = FileSystem::extension($filename);

        $newName = "{$name}.{$extension}";

        if ($newName !== $filename) {
            if ($model->files()->has($newName)) {
                if ($this->request->isXmlHttpRequest()) {
                    return JsonResponse::error($this->translate('panel.files.cannotRename.fileAlreadyExists'), ResponseStatus::InternalServerError);
                }
                $this->panel->notify($this->translate('panel.files.cannotRename.fileAlreadyExists'), 'error');
            } else {
                $dirname = dirname($file->path());
                $destination = FileSystem::joinPaths($dirname, $newName);

                FileSystem::move($file->path(), $destination);

                $metadataFile = $file->path() . $this->config->getString('system.files.metadataExtension');

                if (FileSystem::exists($metadataFile)) {
                    FileSystem::move($metadataFile, $destination . $this->config->getString('system.files.metadataExtension'));
                }

                $previousPath = $file->path();

                $file = $fileFactory->make($destination);

                $this->events->dispatch(new FileAfterRenameEvent($file, $previousPath));

                $this->updateLastModifiedTime($model);

                // Script requests get the message with the response
                if (!$this->request->isXmlHttpRequest()) {
                    $this->panel->notify($this->translate('panel.files.renamed'), 'success');
                }
            }
        }

        if ($this->request->isXmlHttpRequest()) {
            return JsonResponse::success($this->translate('panel.files.renamed'), data: [
                'filename'  => $newName,
                'type'      => $file->type(),
                'thumbnail' => $this->getThumbnailUri($file),
                'html'      => $this->view('@panel._files.file.item', ['file' => $file, 'model' => $model, 'columns' => (array) $this->request->input()->get('columns', ['date', 'size'])]),
            ]);
        }

        return $this->redirect($this->generateRoute('panel.files.edit', [...$routeParams->toArray(), 'filename' => $newName]));
    }

    /**
     * FilesController@replace action
     */
    #[Permission('panel.files.replace')]
    public function replace(RouteParams $routeParams, FileUploader $fileUploader): JsonResponse|Response
    {
        $model = $this->getModel($routeParams);

        $filename = $routeParams->get('filename');

        $file = $model?->files()->get($filename);

        if ($model === null || $file === null) {
            if ($this->request->isXmlHttpRequest()) {
                return JsonResponse::error($this->translate('panel.files.cannotReplace.fileNotFound'), ResponseStatus::InternalServerError);
            }
            $this->panel->notify($this->translate('panel.files.cannotReplace.fileNotFound'), 'error');
            return $this->redirectToReferer();
        }

        if (!$this->request->files()->isEmpty()) {
            $files = $this->request->files()->getAll();

            if (count($files) > 1) {
                if ($this->request->isXmlHttpRequest()) {
                    return JsonResponse::error($this->translate('panel.files.cannotReplace.multipleFiles'), ResponseStatus::BadRequest);
                }
                $this->panel->notify($this->translate('panel.files.cannotReplace.multipleFiles'), 'error');
                return $this->redirect($this->generateRoute('panel.files.edit', $routeParams->toArray()));
            }

            try {
                $file = $fileUploader->replace($files[0], $file);
            } catch (TranslatedException $e) {
                if ($this->request->isXmlHttpRequest()) {
                    return JsonResponse::error($this->translate('upload.error', $this->translate($e->getLanguageString())), ResponseStatus::InternalServerError);
                }
                $this->panel->notify($this->translate('upload.error', $this->translate($e->getLanguageString())), 'error');
                return $this->redirect($this->generateRoute('panel.files.edit', $routeParams->toArray()));
            }
        }

        $this->updateLastModifiedTime($model);

        if ($this->request->isXmlHttpRequest()) {
            return JsonResponse::success($this->translate('panel.uploader.uploaded'), data: [
                'filename' => $file->name(),
                'html'     => $this->view('@panel._files.file.item', ['file' => $file, 'model' => $model, 'columns' => (array) $this->request->input()->get('columns', ['date', 'size'])]),
            ]);
        }
        $this->panel->notify($this->translate('panel.uploader.uploaded'), 'success');
        return $this->redirect($this->generateRoute('panel.files.edit', $routeParams->toArray()));
    }

    /**
     * @return array<array{File, Page|Site}>
     */
    private function getFiles(): array
    {
        $files = [];

        foreach ($this->site->files() as $fileCollectionItem) {
            $files[] = [$fileCollectionItem, $this->site];
        }

        foreach ($this->pages->all() as $pageCollection) {
            foreach ($pageCollection->files() as $fileCollectionItem) {
                $files[] = [$fileCollectionItem, $pageCollection];
            }
        }

        return Arr::sort($files, sortBy: fn(array $a, array $b) => strnatcasecmp($a[0]->name(), $b[0]->name()));
    }

    private function getModel(RouteParams $routeParams): Page|Site|null
    {
        return match ($routeParams->get('model')) {
            'page'  => $this->pages->find($routeParams->get('id')),
            'site'  => $this->site,
            default => throw new InvalidArgumentException('Invalid model'),
        };
    }

    /**
     * Update last modified time of the given model and of the pages folder, to invalidate the cache
     */
    private function updateLastModifiedTime(Page|Site $model): void
    {
        if ($model instanceof Page && $model->contentFile() !== null) {
            FileSystem::touch($model->contentFile()->path());
        }

        FileSystem::touch($this->pages->path());
    }

    /**
     * Get previous and next file helper
     *
     * @return array{previousFile: ?File, nextFile: ?File}
     */
    private function getPreviousAndNextFile(FileCollection $fileCollection, File $file): array
    {
        $fileIndex = $fileCollection->indexOf($file);

        return [
            'previousFile' => $fileCollection->nth($fileIndex - 1),
            'nextFile'     => $fileCollection->nth($fileIndex + 1),
        ];
    }

    /**
     * Generate actions URIs for a file
     *
     * @return array<string, string>
     */
    private function getActionsUri(File $file, Page|Site $model): array
    {
        $params = ['model' => $model->getModelIdentifier(), 'id' => $model instanceof Page ? $model->route() : '/', 'filename' => $file->name()];
        $actions = [
            'info'    => ['panel.files.edit', $params],
            'rename'  => ['panel.files.rename', $params],
            'replace' => ['panel.files.replace', $params],
            'delete'  => ['panel.files.delete', $params],
        ];
        return Arr::map($actions, fn(array $action): string => $this->app->uri()->route(...$action));
    }

    private function getThumbnailUri(File $file): ?string
    {
        switch ($file->type()) {
            case 'image':
                /** @var Image $file */
                return $file->square(300, 'contain')->uri();
            case 'video':
                return $file->uri();
            default:
                return null;
        }
    }
}
