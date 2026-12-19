<?php

use Formwork\Cms\Site;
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
            'vars'  => fn(Site $site) => ['pages' => $site->descendants()->sortBy('lastModifiedTime', direction: SORT_DESC)->limit(5)],
        ],
    ],
];
