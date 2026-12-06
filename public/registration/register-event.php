<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/registration_bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    registration_verify_csrf();
    $user = registration_current_user();
    if (empty($user['email_verified_at'])) {
        registration_flash('error', 'Verify your email before registering for an event.');
    } else {
        $eventId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
        if (!$eventId || $eventId < 1) registration_flash('error', 'Invalid event.');
        else {
            try {
                registration_flash('success', registration_handle_register(registration_pdo(), (int)$user['id'], $eventId));
            } catch (DomainException $e) {
                registration_flash('error', $e->getMessage());
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') registration_flash('error', 'You already have a registration for this event.');
                else throw $e;
            }
        }
    }
    registration_redirect('register-event.php');
}

$pdo = registration_pdo();
$events = $pdo->query("SELECT e.id, e.title, e.event_date, e.capacity, (SELECT COUNT(*) FROM registrations r WHERE r.event_id=e.id AND r.status='confirmed') AS confirmed_count FROM events e WHERE e.status='active' AND e.event_date > NOW() ORDER BY e.event_date ASC")->fetchAll(PDO::FETCH_ASSOC);
$message = registration_flash('success') ?? registration_flash('error');
$isVerified = !empty($registrationUser['email_verified_at']);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Register for an event</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head><body><main class="container py-5"><h1 class="mb-4">Upcoming events</h1>
<?php if ($message): ?><div class="alert <?= str_contains($message, 'Verify') || str_contains($message, 'Invalid') || str_contains($message, 'already') || str_contains($message, 'not open') ? 'alert-warning' : 'alert-info' ?>"><?= registration_escape($message) ?></div><?php endif; ?>
<?php if (!$isVerified): ?><div class="alert alert-warning">Verify your email before registering.</div><?php endif; ?>
<div class="mb-3"><a class="btn btn-outline-primary" href="my-registrations.php">My registrations</a> <a class="btn btn-outline-primary" href="../tickets/my-tickets.php">My tickets</a></div>
<?php if (!$events): ?><p>No upcoming active events are available.</p><?php else: ?><div class="row g-3"><?php foreach ($events as $event): $remaining=max(0,(int)$event['capacity']-(int)$event['confirmed_count']); ?><div class="col-md-6"><div class="card h-100"><div class="card-body"><h2 class="h5"><?= registration_escape($event['title']) ?></h2><p class="mb-1">Date: <?= registration_escape($event['event_date']) ?></p><p>Seats available: <?= $remaining ?></p><form method="post"><input type="hidden" name="csrf_token" value="<?= registration_escape(registration_csrf_token()) ?>"><input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>"><button class="btn btn-primary" <?= !$isVerified ? 'disabled' : '' ?>>Register</button></form></div></div></div><?php endforeach; ?></div><?php endif; ?></main></body></html>
