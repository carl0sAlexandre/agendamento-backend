<?php
require_once __DIR__ . "/../vendor/autoload.php";

use core\Cors;
use Dotenv\Dotenv;
use Routes\Routes;

Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'America/Sao_Paulo');

header('Content-Type: application/json; charset=utf-8');
Cors::cors();

$routes = new Routes();
$routes->execute($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
