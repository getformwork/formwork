<?php

use Formwork\Collections\Collection;
use Formwork\Translations\Translation;

return fn(Translation $translation) => [
    'tools.backups' => [
        'backup' => [
            'view' => '@panel.tools.sections.backup',
        ],
        'backups' => [
            'title'      => $translation->translate('panel.tools.latestBackups'),
            'view'       => '@panel.tools.sections.backups',
            'attributes' => fn(Collection $backups) => ['id' => 'backups-section', 'hidden' => $backups->isEmpty()],
        ],
    ],

    'tools.updates' => [
        'updates' => [
            'view'       => '@panel.tools.sections.updates',
            'attributes' => ['id' => 'updater-component'],
        ],
    ],

    'tools.info' => [
        'formwork' => [
            'view' => '@panel.tools.sections.formwork',
        ],
        'warnings' => [
            'view' => '@panel.tools.sections.warnings',
            'wrap' => false,
        ],
        'info' => [
            'view' => '@panel.tools.sections.info',
            'wrap' => false,
        ],
    ],

    'tools.logs' => [
        'logs' => [
            'view' => '@panel.tools.sections.logs',
        ],
    ],
];
