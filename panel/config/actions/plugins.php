<?php

use Formwork\Panel\Panel;
use Formwork\Plugins\Plugin;
use Formwork\Translations\Translation;

return function (Panel $panel, Translation $translation) {
    $save = [
        'label'   => $translation->translate('panel.modal.action.save'),
        'icon'    => 'check-circle',
        'variant' => 'accent',
        'submit'  => true,
        'command' => 'save',
    ];

    return [
        'plugins.plugin.header' => [
            'previous' => [
                'label'    => $translation->translate('panel.plugins.previousPlugin'),
                'icon'     => 'chevron-left',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?Plugin $previousPlugin) => $previousPlugin ? $panel->uri("/plugins/{$previousPlugin->id()}/") : null,
                'disabled' => fn(?Plugin $previousPlugin) => $previousPlugin === null,
            ],
            'next' => [
                'label'    => $translation->translate('panel.plugins.nextPlugin'),
                'icon'     => 'chevron-right',
                'iconOnly' => true,
                'class'    => 'show-from-md',
                'uri'      => fn(?Plugin $nextPlugin) => $nextPlugin ? $panel->uri("/plugins/{$nextPlugin->id()}/") : null,
                'disabled' => fn(?Plugin $nextPlugin) => $nextPlugin === null,
            ],
            'save' => $save,
        ],
    ];
};
