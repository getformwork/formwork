<?php

use Formwork\Cms\App;
use Formwork\Cms\Site;
use Formwork\Files\File;
use Formwork\Pages\Page;
use Formwork\Router\Router;
use Formwork\Translations\Translation;

return function (App $app, Router $router, Translation $translation) {
    $fileUri = fn(string $route, File $file, Page|Site $model) => $app->uri()->path($router->generate($route, ['model' => $model->getModelIdentifier(), 'id' => $model->route(), 'filename' => $file->name()]));

    $save = [
        'label'   => $translation->translate('panel.modal.action.save'),
        'icon'    => 'check-circle',
        'variant' => 'accent',
        'submit'  => true,
        'command' => 'save',
    ];

    return [
        'files.index.header' => [
            'upload' => [
                'label'       => $translation->translate('panel.files.upload'),
                'icon'        => 'cloud-upload',
                'variant'     => 'accent',
                'modal'       => 'uploadFileModal',
                'permissions' => 'panel.files.upload',
            ],
        ],

        'files.edit.header' => [
            'previous' => [
                'label'    => $translation->translate('panel.files.previous'),
                'icon'     => 'chevron-left',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?File $previousFile, Page|Site $model) => $previousFile ? $fileUri('panel.files.edit', $previousFile, $model) : null,
                'disabled' => fn(?File $previousFile) => $previousFile === null,
            ],
            'next' => [
                'label'    => $translation->translate('panel.files.next'),
                'icon'     => 'chevron-right',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?File $nextFile, Page|Site $model) => $nextFile ? $fileUri('panel.files.edit', $nextFile, $model) : null,
                'disabled' => fn(?File $nextFile) => $nextFile === null,
            ],
            'rename' => [
                'label'       => $translation->translate('panel.pages.renameFile'),
                'icon'        => 'input-text',
                'iconOnly'    => true,
                'modal'       => 'renameFileModal',
                'modalAction' => fn(File $file, Page|Site $model) => $fileUri('panel.files.rename', $file, $model),
                'data'        => fn(File $file) => ['filename' => $file->name()],
                'permissions' => 'panel.pages.renameFiles',
            ],
            'replace' => [
                'label'       => $translation->translate('panel.pages.replaceFile'),
                'icon'        => 'cloud-upload',
                'iconOnly'    => true,
                'command'     => 'replaceFile',
                'data'        => fn(File $file, Page|Site $model) => ['action' => $fileUri('panel.files.replace', $file, $model), 'extension' => ".{$file->extension()}"],
                'permissions' => 'panel.pages.replaceFiles',
            ],
            'delete' => [
                'label'       => $translation->translate('panel.pages.deleteFile'),
                'icon'        => 'trash',
                'iconOnly'    => true,
                'modal'       => 'deleteFileModal',
                'modalAction' => fn(File $file, Page|Site $model) => $fileUri('panel.files.delete', $file, $model),
                'permissions' => 'panel.pages.deleteFiles',
            ],
            'save' => [
                ...$save,
                'visible' => fn(File $file) => !$file->fields()->isEmpty(),
            ],
        ],

        'files.list.selection' => [
            'delete' => [
                'label'       => $translation->translate('panel.pages.deleteFile'),
                'icon'        => 'trash',
                'variant'     => 'danger',
                'modal'       => 'deleteFileItemModal',
                'class'       => 'action-multiple',
                'permissions' => 'panel.pages.deleteFiles',
            ],
        ],

        'files.list.item' => [
            'more' => [
                'type'     => 'dropdown',
                'label'    => $translation->translate('panel.files.actions'),
                'icon'     => 'ellipsis-v',
                'iconOnly' => true,
                'children' => [
                    'info' => [
                        'label'   => $translation->translate('panel.files.info'),
                        'icon'    => 'info-circle',
                        'command' => 'infoFile',
                        'uri'     => fn(File $file, Page|Site $model) => $fileUri('panel.files.edit', $file, $model),
                    ],
                    'preview' => [
                        'label'   => $translation->translate('panel.pages.previewFile'),
                        'icon'    => 'eye',
                        'command' => 'previewFile',
                        'uri'     => fn(File $file) => $file->uri(),
                        'target'  => fn(File $file) => "formwork-preview-file-{$file->hash()}",
                    ],
                    'separator' => [
                        'type' => 'separator',
                    ],
                    'rename' => [
                        'label'       => $translation->translate('panel.pages.renameFile'),
                        'icon'        => 'input-text',
                        'command'     => 'renameFile',
                        'modal'       => 'renameFileItemModal',
                        'data'        => fn(File $file, Page|Site $model) => ['action' => $fileUri('panel.files.rename', $file, $model)],
                        'permissions' => 'panel.pages.renameFiles',
                    ],
                    'replace' => [
                        'label'       => $translation->translate('panel.pages.replaceFile'),
                        'icon'        => 'cloud-upload',
                        'command'     => 'replaceFile',
                        'data'        => fn(File $file, Page|Site $model) => ['action' => $fileUri('panel.files.replace', $file, $model), 'mimetype' => $file->mimeType()],
                        'permissions' => 'panel.pages.replaceFiles',
                    ],
                    'deleteSeparator' => [
                        'type' => 'separator',
                    ],
                    'delete' => [
                        'label'       => $translation->translate('panel.pages.deleteFile'),
                        'icon'        => 'trash',
                        'command'     => 'deleteFile',
                        'modal'       => 'deleteFileItemModal',
                        'data'        => fn(File $file, Page|Site $model) => ['action' => $fileUri('panel.files.delete', $file, $model)],
                        'permissions' => 'panel.pages.deleteFiles',
                    ],
                ],
            ],
        ],
    ];
};
