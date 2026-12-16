-- Durable event-driven notifications and admin bulk mail.
START TRANSACTION;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  idempotency_key varchar(64) NOT NULL,
  user_id int unsigned NOT NULL,
  event_type varchar(80) NOT NULL,
  entity_type varchar(40) NOT NULL DEFAULT 'account',
  entity_id bigint NOT NULL DEFAULT 0,
  recipient varchar(255) NOT NULL,
  subject varchar(255) NOT NULL,
  payload json NOT NULL,
  status enum('queued','sent','failed') NOT NULL DEFAULT 'queued',
  attempts int NOT NULL DEFAULT 0,
  failure_reason text,
  created_at bigint NOT NULL,
  updated_at bigint NOT NULL,
  sent_at bigint DEFAULT NULL,
  PRIMARY KEY (id), UNIQUE KEY notifications_idempotency_unique (idempotency_key), KEY notifications_user_created_idx (user_id,created_at), KEY notifications_status_idx (status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS notification_outbox (notification_id bigint unsigned NOT NULL, next_attempt_at bigint NOT NULL, locked_at bigint DEFAULT NULL, attempts int NOT NULL DEFAULT 0, PRIMARY KEY(notification_id), KEY notification_outbox_due_idx(next_attempt_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS notification_preferences (user_id int unsigned NOT NULL, event_type varchar(80) NOT NULL, enabled tinyint(1) NOT NULL DEFAULT 1, updated_at bigint NOT NULL, PRIMARY KEY(user_id,event_type)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS notification_campaigns (id bigint unsigned NOT NULL AUTO_INCREMENT, subject varchar(255) NOT NULL, body text NOT NULL, recipient_filter varchar(30) NOT NULL, created_by bigint DEFAULT NULL, created_at bigint NOT NULL, recipient_count int NOT NULL DEFAULT 0, PRIMARY KEY(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS notification_audit_logs (id bigint unsigned NOT NULL AUTO_INCREMENT, admin_id bigint DEFAULT NULL, action varchar(80) NOT NULL, details json NOT NULL, created_at bigint NOT NULL, PRIMARY KEY(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

COMMIT;
