<?php
// Router for the smoke test's PHP built-in server. From the repo root:
//   php -S localhost:8091 -t . mobile/scripts/smoke-server.php
// The built-in server does not pass shell variables into $_SERVER, so CI_ENV is set
// here: CodeIgniter then loads application/config/testing/database.php (fundit_fieldtest)
// and never the development database.
$_SERVER['CI_ENV'] = 'testing';
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && strpos($path, '/index.php') !== 0 && is_file($root . $path)) return false;
chdir($root);
require $root . '/index.php';
