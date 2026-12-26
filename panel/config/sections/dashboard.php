<?php

use Formwork\App;
use Formwork\Translations\Translation;

return fn(Translation $translation) => [
    'dashboard.index' => [
        'welcome' => [
            'view' => '@panel.dashboard.sections.welcome',
            'wrap' => false,
        ],
        'lastModifiedPages' => [
            'title' => $translation->translate('panel.dashboard.lastModifiedPages'),
            'view'  => '@panel.dashboard.sections.last-modified-pages',
            'vars'  => fn(App $app) => ['pages' => $app->pages()->query()->sortBy('lastModifiedTime', SORT_DESC)->limit(5)->get()],
        ],
    ],
];
