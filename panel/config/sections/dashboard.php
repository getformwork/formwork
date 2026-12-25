<?php

use Formwork\App;
use Formwork\Parsers\Json;
use Formwork\Statistics\Statistics;
use Formwork\Translations\Translation;

return fn(Translation $translation) => [
    'dashboard.index' => [
        'welcome' => [
            'view'  => '@panel.dashboard.sections.welcome',
            'width' => '1-3',
            'wrap'  => false,
        ],
        'statistics' => [
            'view'  => '@panel.dashboard.sections.statistics',
            'width' => '2-3',
            'wrap'  => false,
            'vars'  => fn(Statistics $statistics) => ['statistics' => Json::encode($statistics->getChartData())],
        ],
        'lastModifiedPages' => [
            'title' => $translation->translate('panel.dashboard.lastModifiedPages'),
            'view'  => '@panel.dashboard.sections.last-modified-pages',
            'vars'  => fn(App $app) => ['pages' => $app->content('pages')->query()->sortBy('lastModifiedTime', SORT_DESC)->limit(5)->get()],
        ],
    ],
];
