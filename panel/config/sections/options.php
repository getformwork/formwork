<?php

return fn() => [
    'options.site' => [
        'fields' => [
            'view' => '@panel.fields',
            'wrap' => false,
        ],
    ],

    'options.system' => [
        'fields' => [
            'view' => '@panel.fields',
            'wrap' => false,
        ],
    ],
];
