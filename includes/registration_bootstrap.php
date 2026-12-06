<?php
declare(strict_types=1);

// Point this constant at the shared project's bootstrap if its location differs.
$sharedBootstrap = dirname(__DIR__) . '/includes/bootstrap.php';
if (!is_file($sharedBootstrap)) {
    http_response_code(500);
    exit('Shared includes/bootstrap.php is missing. Integrate the shared database and authentication bootstrap first.');
}
require_once $sharedBootstrap;
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/registration.php';
if (!function_exists('require_login')) {
    http_response_code(500);
    exit('Shared authentication must provide require_login().');
}
require_login();
$registrationUser = registration_current_user();
