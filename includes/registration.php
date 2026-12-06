<?php
declare(strict_types=1);

/** Registration module services. Expects shared bootstrap to provide $pdo and auth helpers. */
function registration_pdo(): PDO
{
    global $pdo;
    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Shared bootstrap must provide a PDO connection in $pdo.');
    }
    return $pdo;
}

function registration_current_user(): array
{
    if (!function_exists('current_user')) {
        throw new RuntimeException('Shared authentication must provide current_user().');
    }
    $user = current_user();
    if (!is_array($user) || empty($user['id'])) {
        throw new RuntimeException('Authenticated user is not available.');
    }
    return $user;
}

function registration_csrf_token(): string
{
    if (empty($_SESSION['registration_csrf'])) {
        $_SESSION['registration_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['registration_csrf'];
}

function registration_verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(registration_csrf_token(), $sent)) {
        http_response_code(403);
        exit('Invalid request token. Please go back and try again.');
    }
}

function registration_escape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function registration_ticket_code(PDO $pdo, int $eventId): string
{
    // Retry on the exceptionally unlikely unique-key collision.
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $suffix = strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
        $code = 'EVT' . $eventId . '-' . $suffix;
        $check = $pdo->prepare('SELECT 1 FROM registrations WHERE ticket_code = ? LIMIT 1');
        $check->execute([$code]);
        if (!$check->fetchColumn()) {
            return $code;
        }
    }
    throw new RuntimeException('Unable to allocate a unique ticket code.');
}

function registration_flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['registration_flash'] = [$key, $value];
        return null;
    }
    $flash = $_SESSION['registration_flash'] ?? null;
    unset($_SESSION['registration_flash']);
    return is_array($flash) && ($flash[0] ?? '') === $key ? (string)$flash[1] : null;
}

function registration_redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function registration_handle_register(PDO $pdo, int $userId, int $eventId): string
{
    $pdo->beginTransaction();
    try {
        $eventQuery = $pdo->prepare("SELECT id, capacity, status, event_date FROM events WHERE id = ? FOR UPDATE");
        $eventQuery->execute([$eventId]);
        $event = $eventQuery->fetch(PDO::FETCH_ASSOC);
        if (!$event) {
            throw new DomainException('Event not found.');
        }
        if ($event['status'] !== 'active' || strtotime((string)$event['event_date']) <= time()) {
            throw new DomainException('This event is not open for registration.');
        }
        $existing = $pdo->prepare('SELECT status FROM registrations WHERE user_id = ? AND event_id = ?');
        $existing->execute([$userId, $eventId]);
        if ($existing->fetchColumn() !== false) {
            throw new DomainException('You already have a registration for this event.');
        }
        $count = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'confirmed'");
        $count->execute([$eventId]);
        $confirmed = (int)$count->fetchColumn();
        $isConfirmed = $confirmed < max(0, (int)$event['capacity']);
        $code = $isConfirmed ? registration_ticket_code($pdo, $eventId) : null;
        $insert = $pdo->prepare('INSERT INTO registrations (user_id, event_id, status, ticket_code, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())');
        $insert->execute([$userId, $eventId, $isConfirmed ? 'confirmed' : 'waitlisted', $code]);
        $pdo->commit();
        return $isConfirmed ? 'Registration confirmed. Your ticket is ready.' : 'The event is full. You have been added to the waiting list.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function registration_handle_cancel(PDO $pdo, int $userId, int $registrationId): string
{
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare('SELECT id, event_id, status FROM registrations WHERE id = ? AND user_id = ?');
        $find->execute([$registrationId, $userId]);
        $registration = $find->fetch(PDO::FETCH_ASSOC);
        if (!$registration) throw new DomainException('Registration not found.');

        // Serialize capacity changes per event, including concurrent cancellation/promotion.
        $lock = $pdo->prepare('SELECT id FROM events WHERE id = ? FOR UPDATE');
        $lock->execute([(int)$registration['event_id']]);
        if (!$lock->fetchColumn()) throw new DomainException('Event not found.');
        $find->execute([$registrationId, $userId]);
        $registration = $find->fetch(PDO::FETCH_ASSOC);
        if (!$registration) throw new DomainException('Registration not found.');
        if (!in_array($registration['status'], ['confirmed', 'waitlisted'], true)) {
            throw new DomainException('This registration has already been cancelled.');
        }
        $cancel = $pdo->prepare("UPDATE registrations SET status = 'cancelled', ticket_code = NULL, updated_at = NOW() WHERE id = ? AND user_id = ? AND status IN ('confirmed','waitlisted')");
        $cancel->execute([$registrationId, $userId]);
        if ($cancel->rowCount() !== 1) throw new DomainException('This registration has already been cancelled.');
        $message = 'Registration cancelled.';
        if ($registration['status'] === 'confirmed') {
            $next = $pdo->prepare("SELECT id FROM registrations WHERE event_id = ? AND status = 'waitlisted' ORDER BY created_at ASC, id ASC LIMIT 1 FOR UPDATE");
            $next->execute([(int)$registration['event_id']]);
            $promoteId = $next->fetchColumn();
            if ($promoteId !== false) {
                $code = registration_ticket_code($pdo, (int)$registration['event_id']);
                $promote = $pdo->prepare("UPDATE registrations SET status = 'confirmed', ticket_code = ?, updated_at = NOW() WHERE id = ? AND status = 'waitlisted'");
                $promote->execute([$code, (int)$promoteId]);
                $message .= ' The earliest waitlisted user has been promoted.';
            }
        }
        $pdo->commit();
        return $message;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
