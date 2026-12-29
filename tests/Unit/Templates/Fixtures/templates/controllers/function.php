<?php

use Formwork\Config\Config;
use Formwork\Pages\Page;
use Formwork\Site;

return fn(Page $page, Site $currentSite, Config $config, string $suffix = 'default'): array => [
    'title' => implode('|', [$page->title, $currentSite === $site, $config::class, $suffix]),
];
