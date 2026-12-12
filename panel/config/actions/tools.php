<?php

use Formwork\Files\File;
use Formwork\Panel\Panel;
use Formwork\Translations\Translation;

return fn(Panel $panel, Translation $translation) => [
    'tools.backups.toolbar' => [
        'make' => [
            'label'       => $translation->translate('panel.backup.backup'),
            'icon'        => 'clock-rotate-left',
            'variant'     => 'secondary',
            'command'     => 'make-backup',
            'permissions' => 'panel.backup.make',
        ],
    ],

    'tools.backups.item' => [
        'delete' => [
            'label'       => $translation->translate('panel.tools.backup.delete'),
            'icon'        => 'trash',
            'iconOnly'    => true,
            'command'     => 'deleteFile',
            'data'        => fn(File $backup) => ['action' => $panel->uri('/backup/delete/' . rawurlencode(base64_encode($backup->name())) . '/')],
            'permissions' => 'panel.backup.delete',
        ],
    ],

    'tools.logs.toolbar' => [
        'refresh' => [
            'label'   => $translation->translate('panel.tools.logs.refresh'),
            'icon'    => 'arrows-rotate-clockwise',
            'variant' => 'secondary',
            'submit'  => true,
        ],
        'clear' => [
            'label'       => $translation->translate('panel.tools.logs.clear'),
            'icon'        => 'trash',
            'variant'     => 'danger',
            'command'     => 'clearLog',
            'data'        => fn(string $channel) => ['action' => $panel->uri('/tools/logs/' . rawurlencode($channel) . '/clear/')],
            'permissions' => 'panel.tools.logs.clear',
        ],
    ],

    'tools.updates.toolbar' => [
        'install' => [
            'label'       => $translation->translate('panel.updates.install'),
            'icon'        => 'cloud-download',
            'variant'     => 'accent',
            'command'     => 'install-updates',
            'permissions' => 'panel.updates.update',
        ],
    ],
];
