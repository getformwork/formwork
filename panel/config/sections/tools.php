<?php

use Formwork\Translations\Translation;

return fn(Translation $translation) => [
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
