<?php

use Formwork\Panel\Panel;
use Formwork\Translations\Translation;

return fn(Panel $panel, Translation $translation) => [
    'dashboard.welcome.toolbar' => [
        'newPage' => [
            'label'       => $translation->translate('panel.pages.newPage'),
            'icon'        => 'plus-circle',
            'variant'     => 'accent',
            'modal'       => 'newPageModal',
            'permissions' => 'panel.pages.create',
        ],
        'clearCache' => [
            'type'        => 'group',
            'label'       => $translation->translate('panel.cache.clear'),
            'icon'        => 'cache-clear',
            'variant'     => 'secondary',
            'command'     => 'clear-cache',
            'permissions' => 'panel.cache.clear',
            'children'    => [
                'pages' => [
                    'label'   => $translation->translate('panel.cache.clear.pages'),
                    'command' => 'clear-pages-cache',
                ],
                'images' => [
                    'label'   => $translation->translate('panel.cache.clear.images'),
                    'command' => 'clear-images-cache',
                ],
                'config' => [
                    'label'   => $translation->translate('panel.cache.clear.config'),
                    'command' => 'clear-config-cache',
                ],
                'separator' => [
                    'type' => 'separator',
                ],
                'all' => [
                    'label'   => $translation->translate('panel.cache.clear.all'),
                    'command' => 'clear-all-cache',
                ],
            ],
        ],
        'backups' => [
            'label'       => $translation->translate('panel.tools.backups'),
            'icon'        => 'clock-rotate-left',
            'variant'     => 'secondary',
            'uri'         => $panel->uri('/tools/backups/'),
            'permissions' => 'panel.tools.backups',
        ],
        'updates' => [
            'label'       => $translation->translate('panel.updates.check'),
            'icon'        => 'arrows-rotate-clockwise',
            'variant'     => 'secondary',
            'uri'         => $panel->uri('/tools/updates/'),
            'permissions' => 'panel.tools.updates',
        ],
    ],
];
