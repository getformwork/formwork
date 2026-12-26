<?php

use Formwork\Panel\DateFormats;

return fn() => [
    'dateFormats' => [
        'date'      => DateFormats::date(),
        'hour'      => DateFormats::hour(),
        'timezones' => DateFormats::timezones(),
    ],
];
