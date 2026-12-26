<?php

use Formwork\Panel\Panel;
use Formwork\Translations\Translation;
use Formwork\Users\User;
use Formwork\Users\UserPolicy;

return function (Panel $panel, Translation $translation, UserPolicy $userPolicy) {
    $save = [
        'label'   => $translation->translate('panel.modal.action.save'),
        'icon'    => 'check-circle',
        'variant' => 'accent',
        'submit'  => true,
        'command' => 'save',
    ];

    return [
        'users.index.header' => [
            'newUser' => [
                'label'       => $translation->translate('panel.users.newUser'),
                'icon'        => 'plus-circle',
                'variant'     => 'accent',
                'modal'       => 'newUserModal',
                'permissions' => 'panel.users.create',
            ],
        ],

        'users.profile.header' => [
            'previous' => [
                'label'    => $translation->translate('panel.users.previousUser'),
                'icon'     => 'chevron-left',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?User $previousUser) => $previousUser ? $panel->uri("/users/{$previousUser->username()}/profile/") : null,
                'disabled' => fn(?User $previousUser) => $previousUser === null,
                'visible'  => fn(User $user) => $userPolicy->canEdit($user, by: $panel->user()),
            ],
            'next' => [
                'label'    => $translation->translate('panel.users.nextUser'),
                'icon'     => 'chevron-right',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?User $nextUser) => $nextUser ? $panel->uri("/users/{$nextUser->username()}/profile/") : null,
                'disabled' => fn(?User $nextUser) => $nextUser === null,
                'visible'  => fn(User $user) => $userPolicy->canEdit($user, by: $panel->user()),
            ],
            'delete' => [
                'label'    => $translation->translate('panel.users.deleteUser'),
                'icon'     => 'trash',
                'iconOnly' => true,
                'command'  => 'deleteUser',
                'data'     => fn(User $user) => ['action' => $panel->uri("/users/{$user->username()}/delete/")],
                'disabled' => fn(User $user) => !$userPolicy->canDelete($user, by: $panel->user()),
                'visible'  => fn(User $user) => $userPolicy->canEdit($user, by: $panel->user()),
            ],
            'save' => [
                ...$save,
                'visible' => fn(User $user) => $userPolicy->canEdit($user, by: $panel->user()),
            ],
        ],

        'users.index.item' => [
            'more' => [
                'type'     => 'dropdown',
                'label'    => $translation->translate('panel.user.actions'),
                'icon'     => 'ellipsis-v',
                'iconOnly' => true,
                'children' => [
                    'delete' => [
                        'label'    => $translation->translate('panel.users.deleteUser'),
                        'icon'     => 'trash',
                        'command'  => 'deleteUser',
                        'data'     => fn(User $user) => ['action' => $panel->uri("/users/{$user->username()}/delete/")],
                        'disabled' => fn(User $user) => !$userPolicy->canDelete($user, by: $panel->user()),
                    ],
                ],
            ],
        ],

        'users.profile.image' => [
            'more' => [
                'type'     => 'dropdown',
                'label'    => $translation->translate('panel.user.image.actions'),
                'icon'     => 'ellipsis-v',
                'iconOnly' => true,
                'visible'  => fn(User $user) => $userPolicy->canEdit($user, by: $panel->user()) && $user->image() !== null,
                'children' => [
                    'delete' => [
                        'label'   => $translation->translate('panel.user.image.delete'),
                        'icon'    => 'user-image-slash',
                        'command' => 'deleteUserImage',
                        'data'    => fn(User $user) => ['action' => $panel->uri("/users/{$user->username()}/image/delete/")],
                    ],
                ],
            ],
        ],
    ];
};
