# Member 3: Registration, cancellation, and tickets

This module assumes the shared project provides `includes/bootstrap.php`. That file must start/configure the shared session as needed, create a PDO connection in `$pdo`, and load the shared `current_user()`, `require_login()`, and `is_logged_in()` helpers. `current_user()` must return an array containing `id` and `email_verified_at`. Authentication remains owned by Member 1.

## Files

- `includes/registration.php`: transaction-backed service functions and request helpers.
- `includes/registration_bootstrap.php`: connects this module to the shared bootstrap and enforces login.
- `public/registration/register-event.php`: active upcoming events and registration form.
- `public/registration/cancel-registration.php`: ownership-checked cancellation and promotion.
- `public/registration/my-registrations.php`: the current user's registrations.
- `public/tickets/my-tickets.php`: only the current user's confirmed tickets.
- `database/member-3-registration-constraints.sql`: proposed constraints/indexes for review; it does not create tables.

If the shared bootstrap is in a different location, update `$sharedBootstrap` in `includes/registration_bootstrap.php`. All pages use the shared event and registration tables. The code expects `events.status = 'active'`, future `events.event_date`, and the columns listed in the SQL file.

## Database integration

Ask Members 1 and 2 to compare their schema against the SQL file before running it. The `UNIQUE(user_id,event_id)` rule intentionally prevents re-registration after cancellation, matching the requirement that a cancelled registration is never reactivated. `UNIQUE(ticket_code)` permits multiple NULL values on MySQL and prevents duplicate issued codes. Resolve existing duplicates first. Both tables must use InnoDB for row locks and transactions. The module does not create or rename shared tables.

The event row is locked before capacity is counted or a cancellation/promotion is processed. This serializes registrations for a given event and prevents two requests from taking its final seat. Waitlist selection is ordered by `created_at`, then `id`.

## XAMPP setup

1. Put the merged project under `C:\xampp\htdocs\event-registration` (or another Apache document root).
2. Merge Members 1 and 2's shared `includes/bootstrap.php` and authentication/database setup. Point `$sharedBootstrap` at it if needed.
3. Import the team's shared schema into the common MySQL database. Review and apply `database/member-3-registration-constraints.sql` only after coordinating with the schema owners.
4. Ensure PDO is configured for MySQL with exception mode enabled and both shared tables use InnoDB.
5. Open `/event-registration/public/registration/register-event.php` in the browser and verify the auth stub/session is active. For deployment, configure the application's Apache document root to `public/`.

Bootstrap 5 is loaded from jsDelivr by the pages, so the browser needs network access. The application backend itself uses PHP, PDO, MySQL, and Apache only.

## Manual test checklist

Use two verified accounts and one unverified account; set up an active future event with a small capacity.

1. Unauthenticated visitors are redirected/blocked by the shared `require_login()`; a logged-in unverified user sees the verification message and cannot submit registration.
2. A verified user registering while a seat is available gets `confirmed` and a non-NULL ticket code.
3. Submitting the same event again is rejected. The unique user/event constraint also prevents a race from creating duplicates.
4. Fill the last seat and submit registrations from two separate sessions at nearly the same time. Exactly one should be confirmed; the other should be waitlisted.
5. Register when full; the row is `waitlisted` with a NULL ticket code.
6. Cancel both confirmed and waitlisted registrations. A user cannot cancel another account's registration by changing the posted ID.
7. With at least two waitlisted users, cancel a confirmed attendee. The oldest waitlisted row becomes confirmed and receives a unique ticket code; the next remains waitlisted.
8. Cancel a registration, then try to submit again for that event. It remains cancelled and the repeat is rejected.
9. Verify My Tickets contains only the signed-in user's confirmed rows; waitlisted/cancelled rows and other users' tickets never appear.

## Git workflow

The current checkout is on `main`. Create/use the requested feature branch before committing:

```sh
git switch -c feature/member-3-registration
git add includes/registration.php includes/registration_bootstrap.php public/registration public/tickets database/member-3-registration-constraints.sql MEMBER-3-README.md
git commit -m "Add event registration and ticket module"
git push -u origin feature/member-3-registration
```

If the branch already exists locally, use `git switch feature/member-3-registration` instead of the `-c` form.

## Integration with Members 1 and 2

- Member 1: expose the shared PDO connection as `$pdo`, load auth helpers, and include `email_verified_at` in `current_user()`.
- Member 2: confirm event field names, active status value, event date semantics, and capacity type match this module.
- Both: validate the common registration schema and constraints before applying the provided SQL. Add navigation links to the registration and ticket pages in the shared layout if desired.
