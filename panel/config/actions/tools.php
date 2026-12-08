<?php

use Formwork\Panel\Panel;
use Formwork\Translations\Translation;

return fn(Panel $panel, Translation $translation) => [
    'tools.backups.item' => [
        'delete' => [
            'label'       => $translation->translate('panel.tools.backup.delete'),
            'icon'        => 'trash',
            'iconOnly'    => true,
            'modal'       => 'deleteFileModal',
            'modalAction' => fn(array $backup) => $panel->uri("/backup/delete/{$backup['encodedName']}/"),
            'permissions' => 'panel.backup.delete',
        ],
    ],
];
