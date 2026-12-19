<?php

use Formwork\Cms\Site;
use Formwork\Pages\Page;
use Formwork\Panel\ContentHistory\ContentHistory;
use Formwork\Panel\Panel;
use Formwork\Translations\Translation;

return function (Panel $panel, Site $site, Translation $translation) {
    $pageUri = fn(Page $page, string $action = 'edit') => $panel->uri('/pages/' . trim($page->route() ?? '', '/') . "/{$action}/");

    // Pages whose children are shown in their own tree, instead of being expanded in the tree of the page
    $hasSubtree = fn(Page $page, bool $includeChildren) => $includeChildren && $page->hasChildren() && $page->scheme()->options()->get('children.subtree', false) === true;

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

        'pages.index.toolbar' => [
            'expandAll' => [
                'label'    => $translation->translate('panel.pages.pages.expandAll'),
                'icon'     => 'chevron-down',
                'variant'  => 'secondary',
                'command'  => 'expand-all-pages',
                'disabled' => true,
            ],
            'collapseAll' => [
                'label'    => $translation->translate('panel.pages.pages.collapseAll'),
                'icon'     => 'chevron-up',
                'variant'  => 'secondary',
                'command'  => 'collapse-all-pages',
                'disabled' => true,
            ],
            'reorder' => [
                'label'    => $translation->translate('panel.pages.pages.reorder'),
                'icon'     => 'reorder-v',
                'variant'  => 'secondary',
                'command'  => 'reorder-pages',
                'disabled' => true,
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
                        'command'     => 'deletePage',
                        'data'        => fn(Page $page, ?string $currentLanguage) => ['action' => $pageUri($page, 'delete') . ($currentLanguage ? "language/{$currentLanguage}/" : '')],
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
                            'label' => $page->languages()->available()->has($language)
                                ? $translation->translate('panel.pages.languages.editLanguage', "{$language->nativeName()} ({$language->code()})")
                                : $translation->translate('panel.pages.languages.addLanguage', "{$language->nativeName()} ({$language->code()})"),
                            'uri' => $pageUri($page) . "language/{$language->code()}/",
                        ];
                    }
                    return $children;
                },
            ],
            'save' => [
                'type'       => 'group',
                'label'      => fn(?ContentHistory $history) => $history?->isJustCreated() ? $translation->translate('panel.pages.publish') : $translation->translate('panel.pages.save'),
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

        'pages.tree.item' => [
            'children' => [
                'label'    => $translation->translate('panel.pages.viewChildren'),
                'icon'     => 'pages-level-down',
                'iconOnly' => true,
                'class'    => 'show-from-lg',
                'uri'      => fn(Page $page) => $pageUri($page, 'tree'),
                'visible'  => $hasSubtree,
            ],
            'view' => [
                'label'    => $translation->translate('panel.pages.viewPage'),
                'icon'     => 'arrow-right-up-box',
                'iconOnly' => true,
                'uri'      => fn(Page $page) => $page->uri(includeLanguage: false),
                'target'   => fn(Page $page) => "formwork-view-page-{$page->uid()}",
                'disabled' => fn(Page $page) => !$page->published() || !$page->routable(),
            ],
            'more' => [
                'type'     => 'dropdown',
                'label'    => $translation->translate('panel.pages.page.actions'),
                'icon'     => 'ellipsis-v',
                'iconOnly' => true,
                'children' => [
                    'edit' => [
                        'label' => $translation->translate('panel.pages.edit'),
                        'icon'  => 'pencil',
                        'uri'   => fn(Page $page) => $pageUri($page),
                    ],
                    'children' => [
                        'label'   => $translation->translate('panel.pages.viewChildren'),
                        'icon'    => 'pages-level-down',
                        'class'   => 'hide-from-lg',
                        'uri'     => fn(Page $page) => $pageUri($page, 'tree'),
                        'visible' => $hasSubtree,
                    ],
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
                        'command'     => 'deletePageItem',
                        'data'        => fn(Page $page) => ['action' => $pageUri($page, 'delete')],
                        'disabled'    => fn(Page $page) => !$page->isDeletable(),
                        'permissions' => 'panel.pages.delete',
                    ],
                ],
            ],
        ],
    ];
};
