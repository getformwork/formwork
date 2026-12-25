<?php

use Formwork\Cms\App;

require __DIR__ . '/vendor/autoload.php';

// Keep this file valid on older PHP versions, so that Composer can report the required one
$app = new App(__DIR__);
$app->run();
