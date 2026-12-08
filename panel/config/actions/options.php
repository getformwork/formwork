<?php

use Formwork\Translations\Translation;

return function (Translation $translation) {
    $save = [
        'label'   => $translation->translate('panel.modal.action.save'),
        'icon'    => 'check-circle',
        'variant' => 'accent',
        'submit'  => true,
        'command' => 'save',
    ];

    return [
        'options.site.header' => [
            'save' => [...$save, 'class' => 'button-right'],
        ],

        'options.system.header' => [
            'save' => [...$save, 'class' => 'button-right'],
        ],
    ];
};
