<?php

use Formwork\Translations\Translation;

return fn(Translation $translation) => [
    'statistics.index' => [
        'chart' => [
            'view' => '@panel.statistics.sections.chart',
            'wrap' => false,
        ],
        'totals' => [
            'view' => '@panel.statistics.sections.totals',
        ],
        'pageViews' => [
            'title' => $translation->translate('panel.statistics.totalVisits'),
            'view'  => '@panel.statistics.sections.page-views',
        ],
        'sources' => [
            'title' => $translation->translate('panel.statistics.sources'),
            'view'  => '@panel.statistics.sections.sources',
            'width' => '1-2',
        ],
        'devices' => [
            'title' => $translation->translate('panel.statistics.devices'),
            'view'  => '@panel.statistics.sections.devices',
            'width' => '1-2',
        ],
    ],
];
