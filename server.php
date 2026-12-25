<?php

$root = $_SERVER['DOCUMENT_ROOT'];
$path = $_SERVER['SCRIPT_NAME'];

// Serve only the files allowed by the `mod_rewrite` rules defined in the `.htaccess` file of the site
if (
    is_file($root . $path)
    && preg_match('~^/(?!.*\.(?i:php\d?|phtml|phar)(/|$))(assets/|\.well-known/|[^/.][^/]*\.(html|ico|jpe?g|png|svg|txt|webmanifest|webp|xml)$)~', $path)
) {
    return false;
}

// Log requests to the console as if they were not rewritten
register_shutdown_function(fn() => error_log(sprintf(
    '%s:%d [%d]: %s %s',
    $_SERVER['REMOTE_ADDR'],
    $_SERVER['REMOTE_PORT'],
    http_response_code(),
    $_SERVER['REQUEST_METHOD'],
    $_SERVER['REQUEST_URI'],
), 4));

$_SERVER['SCRIPT_FILENAME'] = $root . DIRECTORY_SEPARATOR . 'index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require $root . '/index.php';
