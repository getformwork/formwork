<?php

return fn() => [
    'pages.index' => [
        'tree' => [
            'view' => '@panel.pages.sections.tree',
        ],
    ],

    'pages.editor' => [
        'fields' => [
            'view' => '@panel.fields',
            'wrap' => false,
        ],
    ],
];
