<?php

use Formwork\Cms\App;
use Formwork\Router\Router;
use Formwork\Translations\Translation;

return function (App $app, Router $router, Translation $translation) {
    return [
        'statistics.index.header' => [
            'download' => [
                'type'        => 'dropdown',
                'label'       => $translation->translate('panel.statistics.download'),
                'icon'        => 'cloud-download',
                'variant'     => 'accent',
                'permissions' => 'panel.statistics.download',
                'children'    => [
                    'tsv' => [
                        'label' => $translation->translate('panel.statistics.download.tsv'),
                        'uri'   => $app->uri()->path($router->generate('panel.statistics.download', ['format' => 'tsv'])),
                    ],
                    'csv' => [
                        'label' => $translation->translate('panel.statistics.download.csv'),
                        'uri'   => $app->uri()->path($router->generate('panel.statistics.download', ['format' => 'csv'])),
                    ],
                ],
            ],
        ],
    ];
};
