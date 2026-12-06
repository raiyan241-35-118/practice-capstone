-- Review with Members 1 and 2 before applying to the shared database.
-- Assumes the shared events and registrations tables already exist and use InnoDB.
-- Resolve any existing duplicate user/event rows or duplicate non-NULL ticket codes first.
ALTER TABLE registrations
  ADD CONSTRAINT uq_registrations_user_event UNIQUE (user_id, event_id),
  ADD CONSTRAINT uq_registrations_ticket_code UNIQUE (ticket_code),
  ADD INDEX idx_registrations_event_status_queue (event_id, status, created_at, id),
  ADD INDEX idx_registrations_user_status (user_id, status);

-- Required shared columns: registrations(id,user_id,event_id,status,ticket_code,
-- checked_in_at,created_at,updated_at), events(id,title,event_date,capacity,status).
-- Foreign keys from registrations(user_id,event_id) to users(id), events(id) should
-- already be defined by the shared schema; do not add duplicate foreign keys.
