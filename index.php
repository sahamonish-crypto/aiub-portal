<?php
declare(strict_types=1);

session_start();

ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/routes.php';

$page = $_GET['page'] ?? 'home';
dispatch($page);
