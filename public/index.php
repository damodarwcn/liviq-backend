<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Normalize SCRIPT_NAME when rewritten from a subdirectory (e.g. /liviq_backend -> public/index.php)
if (
    isset($_SERVER['SCRIPT_NAME'], $_SERVER['REQUEST_URI']) &&
    str_contains($_SERVER['SCRIPT_NAME'], '/public/index.php') &&
    ! preg_match('#/public(/|$|\?)#', $_SERVER['REQUEST_URI'])
) {
    $_SERVER['SCRIPT_NAME'] = str_replace('/public/index.php', '/index.php', $_SERVER['SCRIPT_NAME']);
    $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
}

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
