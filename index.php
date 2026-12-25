<?php

use Formwork\Cms\App;

const ROOT_PATH = __DIR__;
const SYSTEM_PATH = ROOT_PATH . '/formwork';

require SYSTEM_PATH . '/bootstrap.php';

// Keep this file valid on older PHP versions, so that the version check of the bootstrap can run
$app = new App();
$app->run();
