<?php

use Formwork\Panel\Panel;
use Formwork\Users\User;
use Formwork\Users\UserPolicy;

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
            'visible' => fn(Panel $panel, User $user, UserPolicy $userPolicy) => $userPolicy->canEdit($user, by: $panel->user()),
        ],
    ],
];
