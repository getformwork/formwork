<?php

use Formwork\Cms\App;
use Formwork\Cms\Site;
use Formwork\Files\File;
use Formwork\Pages\Page;
use Formwork\Panel\ContentHistory\ContentHistory;
use Formwork\Panel\Panel;
use Formwork\Plugins\Plugin;
use Formwork\Router\Router;
use Formwork\Translations\Translation;
use Formwork\Users\User;

return function (App $app, Panel $panel, Router $router, Site $site, Translation $translation) {
    $pageUri = fn(Page $page, string $action = 'edit') => $panel->uri('/pages/' . trim($page->route() ?? '', '/') . "/{$action}/");

    $fileUri = fn(string $route, File $file, Page|Site $model) => $app->uri()->path($router->generate($route, ['model' => $model->getModelIdentifier(), 'id' => $model->route(), 'filename' => $file->name()]));

    $save = [
        'label'   => $translation->translate('panel.modal.action.save'),
        'icon'    => 'check-circle',
        'variant' => 'accent',
        'submit'  => true,
        'command' => 'save',
    ];

    return [
        'pages.index.header' => [
            'newPage' => [
                'label'       => $translation->translate('panel.pages.newPage'),
                'icon'        => 'plus-circle',
                'variant'     => 'accent',
                'modal'       => 'newPageModal',
                'permissions' => 'panel.pages.create',
            ],
        ],

        'pages.editor.header' => [
            'previous' => [
                'label'    => $translation->translate('panel.pages.previous'),
                'icon'     => 'chevron-left',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?Page $previousPage) => $previousPage ? $pageUri($previousPage) : null,
                'disabled' => fn(?Page $previousPage) => $previousPage === null,
            ],
            'next' => [
                'label'    => $translation->translate('panel.pages.next'),
                'icon'     => 'chevron-right',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?Page $nextPage) => $nextPage ? $pageUri($nextPage) : null,
                'disabled' => fn(?Page $nextPage) => $nextPage === null,
            ],
            'view' => [
                'label'    => $translation->translate('panel.pages.viewPage'),
                'icon'     => 'arrow-right-up-box',
                'iconOnly' => true,
                'uri'      => fn(Page $page, ?string $currentLanguage) => $page->uri(includeLanguage: $currentLanguage ?: true),
                'target'   => fn(Page $page) => "formwork-view-page-{$page->uid()}",
                'disabled' => fn(Page $page) => !$page->published() || !$page->routable(),
            ],
            'preview' => [
                'label'      => $translation->translate('panel.pages.preview'),
                'icon'       => 'eye',
                'iconOnly'   => true,
                'submit'     => true,
                'command'    => 'preview',
                'formAction' => fn(Page $page) => $pageUri($page, 'preview'),
                'target'     => fn(Page $page) => "formwork-preview-{$page->uid()}",
            ],
            'more' => [
                'type'     => 'dropdown',
                'label'    => $translation->translate('panel.pages.page.actions'),
                'icon'     => 'ellipsis-v',
                'iconOnly' => true,
                'children' => [
                    'duplicate' => [
                        'label'       => $translation->translate('panel.pages.duplicatePage'),
                        'icon'        => 'duplicate',
                        'modal'       => 'duplicatePageModal',
                        'modalAction' => fn(Page $page) => $pageUri($page, 'duplicate'),
                        'data'        => fn(Page $page) => ['duplicate-title' => $translation->translate('panel.pages.duplicatePage.title', $page->title())],
                        'disabled'    => fn(Page $page) => !$page->isDuplicable(),
                        'permissions' => 'panel.pages.duplicate',
                    ],
                    'separator' => [
                        'type' => 'separator',
                    ],
                    'delete' => [
                        'label'       => $translation->translate('panel.pages.deletePage'),
                        'icon'        => 'trash',
                        'modal'       => 'deletePageModal',
                        'modalAction' => fn(Page $page, ?string $currentLanguage) => $pageUri($page, 'delete') . ($currentLanguage ? "language/{$currentLanguage}/" : ''),
                        'disabled'    => fn(Page $page) => !$page->isDeletable(),
                        'permissions' => 'panel.pages.delete',
                    ],
                ],
            ],
            'languages' => [
                'type'       => 'dropdown',
                'label'      => $translation->translate('panel.pages.languages'),
                'labelClass' => 'show-from-md',
                'icon'       => 'translate',
                'variant'    => 'accent',
                'badge'      => fn(?string $currentLanguage) => $currentLanguage ?: null,
                'visible'    => $site->languages()->hasMultiple(),
                'children'   => function (Page $page) use ($site, $translation, $pageUri) {
                    $children = [];
                    foreach ($site->languages()->available() as $language) {
                        $children[$language->code()] = [
                            'label' => $translation->translate(
                                $page->languages()->available()->has($language) ? 'panel.pages.languages.editLanguage' : 'panel.pages.languages.addLanguage',
                                "{$language->nativeName()} ({$language->code()})"
                            ),
                            'uri' => $pageUri($page) . "language/{$language->code()}/",
                        ];
                    }
                    return $children;
                },
            ],
            'save' => [
                'type'       => 'group',
                'label'      => fn(?ContentHistory $history) => $translation->translate($history?->isJustCreated() ? 'panel.pages.publish' : 'panel.pages.save'),
                'icon'       => 'check-circle',
                'variant'    => 'accent',
                'submit'     => true,
                'formAction' => fn(?ContentHistory $history) => $history?->isJustCreated() ? '?publish=true' : null,
                'children'   => [
                    'saveOnly' => [
                        'label'      => $translation->translate('panel.pages.saveOnly'),
                        'submit'     => true,
                        'formAction' => '?publish=false',
                        'visible'    => fn(?ContentHistory $history) => $history?->isJustCreated() ?? false,
                    ],
                    'saveAndCreateNew' => [
                        'label'      => $translation->translate('panel.pages.saveAndCreateNew'),
                        'submit'     => true,
                        'formAction' => '?createNew',
                    ],
                ],
            ],
        ],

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

        'users.index.header' => [
            'newUser' => [
                'label'       => $translation->translate('panel.users.newUser'),
                'icon'        => 'plus-circle',
                'variant'     => 'accent',
                'modal'       => 'newUserModal',
                'permissions' => 'panel.users.create',
            ],
        ],

        'users.profile.header' => [
            'previous' => [
                'label'    => $translation->translate('panel.users.previousUser'),
                'icon'     => 'chevron-left',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?User $previousUser) => $previousUser ? $panel->uri("/users/{$previousUser->username()}/profile/") : null,
                'disabled' => fn(?User $previousUser) => $previousUser === null,
                'visible'  => fn(User $user) => $panel->user()->canChangeOptionsOf($user),
            ],
            'next' => [
                'label'    => $translation->translate('panel.users.nextUser'),
                'icon'     => 'chevron-right',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?User $nextUser) => $nextUser ? $panel->uri("/users/{$nextUser->username()}/profile/") : null,
                'disabled' => fn(?User $nextUser) => $nextUser === null,
                'visible'  => fn(User $user) => $panel->user()->canChangeOptionsOf($user),
            ],
            'delete' => [
                'label'       => $translation->translate('panel.users.deleteUser'),
                'icon'        => 'trash',
                'iconOnly'    => true,
                'modal'       => 'deleteUserModal',
                'modalAction' => fn(User $user) => $panel->uri("/users/{$user->username()}/delete/"),
                'disabled'    => fn(User $user) => !$panel->user()->canDeleteUser($user),
                'visible'     => fn(User $user) => $panel->user()->canChangeOptionsOf($user),
            ],
            'save' => [
                ...$save,
                'visible' => fn(User $user) => $panel->user()->canChangeOptionsOf($user),
            ],
        ],

        'plugins.plugin.header' => [
            'previous' => [
                'label'    => $translation->translate('panel.plugins.previousPlugin'),
                'icon'     => 'chevron-left',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?Plugin $previousPlugin) => $previousPlugin ? $panel->uri("/plugins/{$previousPlugin->id()}/") : null,
                'disabled' => fn(?Plugin $previousPlugin) => $previousPlugin === null,
            ],
            'next' => [
                'label'    => $translation->translate('panel.plugins.nextPlugin'),
                'icon'     => 'chevron-right',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?Plugin $nextPlugin) => $nextPlugin ? $panel->uri("/plugins/{$nextPlugin->id()}/") : null,
                'disabled' => fn(?Plugin $nextPlugin) => $nextPlugin === null,
            ],
            'save' => $save,
        ],

        'options.site.header' => [
            'save' => [...$save, 'class' => 'button-right'],
        ],

        'options.system.header' => [
            'save' => [...$save, 'class' => 'button-right'],
        ],

        'statistics.index.header' => [
            'download' => [
                'type'        => 'dropdown',
                'label'       => $translation->translate('panel.statistics.download'),
                'icon'        => 'cloud-download',
                'variant'     => 'accent',
                'permissions' => 'panel.statistics.download',
                'children'    => [
                    'tsv' => [
                        'label' => $translation->translate('panel.statistics.download.tsv'),
                        'uri'   => $app->uri()->path($router->generate('panel.statistics.download', ['format' => 'tsv'])),
                    ],
                    'csv' => [
                        'label' => $translation->translate('panel.statistics.download.csv'),
                        'uri'   => $app->uri()->path($router->generate('panel.statistics.download', ['format' => 'csv'])),
                    ],
                ],
            ],
        ],
    ];
};
