<?php

use Formwork\Panel\Panel;
use Formwork\Users\User;

return fn() => [
    'users.index' => [
        'users' => [
            'view' => '@panel.users.sections.users',
        ],
    ],

    'users.profile' => [
        'summary' => [
            'view'  => '@panel.users.sections.summary',
            'class' => 'user-summary',
        ],
        'fields' => [
            'view'    => '@panel.fields',
            'wrap'    => false,
            'visible' => fn(Panel $panel, User $user) => $panel->user()->canChangeOptionsOf($user),
        ],
    ],
];
