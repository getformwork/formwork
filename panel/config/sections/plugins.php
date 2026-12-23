<?php

use Formwork\Fields\FieldCollection;

return fn() => [
    'plugins.index' => [
        'plugins' => [
            'view' => '@panel.plugins.sections.plugins',
        ],
    ],

    'plugins.plugin' => [
        'plugin' => [
            'view' => '@panel.plugins.sections.plugin',
        ],
        'fields' => [
            'view'    => '@panel.fields',
            'wrap'    => false,
            'visible' => fn(FieldCollection $fields) => !$fields->isEmpty(),
        ],
    ],
];
