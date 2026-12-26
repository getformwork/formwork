<?php

use Formwork\Panel\Panel;
use Formwork\Translations\Translation;

return fn(Panel $panel, Translation $translation) => [
    'tools.logs.toolbar' => [
        'refresh' => [
            'label'   => $translation->translate('panel.tools.logs.refresh'),
            'icon'    => 'arrows-rotate-clockwise',
            'variant' => 'secondary',
            'submit'  => true,
        ],
        'clear' => [
            'label'       => $translation->translate('panel.tools.logs.clear'),
            'icon'        => 'trash',
            'variant'     => 'danger',
            'command'     => 'clearLog',
            'data'        => fn(string $channel) => ['action' => $panel->uri('/tools/logs/' . rawurlencode($channel) . '/clear/')],
            'permissions' => 'panel.tools.logs.clear',
        ],
    ],
];
