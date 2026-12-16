-- Durable event-driven notifications and admin bulk mail.
BEGIN;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGSERIAL PRIMARY KEY,
  idempotency_key varchar(64) NOT NULL UNIQUE,
  user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  event_type varchar(80) NOT NULL,
  entity_type varchar(40) NOT NULL DEFAULT 'account',
  entity_id bigint NOT NULL DEFAULT 0,
  recipient varchar(255) NOT NULL,
  subject varchar(255) NOT NULL,
  payload jsonb NOT NULL DEFAULT '{}'::jsonb,
  status varchar(20) NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','sent','failed')),
  attempts integer NOT NULL DEFAULT 0,
  failure_reason text,
  created_at bigint NOT NULL,
  updated_at bigint NOT NULL,
  sent_at bigint
);
CREATE INDEX IF NOT EXISTS notifications_user_created_idx ON notifications(user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS notifications_status_idx ON notifications(status, created_at);

CREATE TABLE IF NOT EXISTS notification_outbox (
  notification_id bigint PRIMARY KEY REFERENCES notifications(id) ON DELETE CASCADE,
  next_attempt_at bigint NOT NULL,
  locked_at bigint,
  attempts integer NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS notification_outbox_due_idx ON notification_outbox(next_attempt_at);

CREATE TABLE IF NOT EXISTS notification_preferences (
  user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  event_type varchar(80) NOT NULL,
  enabled boolean NOT NULL DEFAULT true,
  updated_at bigint NOT NULL,
  PRIMARY KEY (user_id,event_type)
);

CREATE TABLE IF NOT EXISTS notification_campaigns (
  id BIGSERIAL PRIMARY KEY,
  subject varchar(255) NOT NULL,
  body text NOT NULL,
  recipient_filter varchar(30) NOT NULL CHECK (recipient_filter IN ('all','active','kyc_approved','selected')),
  created_by bigint,
  created_at bigint NOT NULL,
  recipient_count integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS notification_audit_logs (
  id BIGSERIAL PRIMARY KEY,
  admin_id bigint,
  action varchar(80) NOT NULL,
  details jsonb NOT NULL DEFAULT '{}'::jsonb,
  created_at bigint NOT NULL
);

COMMIT;
