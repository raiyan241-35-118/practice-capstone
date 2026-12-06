<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/registration_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('POST required.'); }
registration_verify_csrf();
$id = filter_input(INPUT_POST, 'registration_id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) registration_flash('error', 'Invalid registration.');
else {
    try { registration_flash('success', registration_handle_cancel(registration_pdo(), (int)$registrationUser['id'], $id)); }
    catch (DomainException $e) { registration_flash('error', $e->getMessage()); }
}
registration_redirect('my-registrations.php');
