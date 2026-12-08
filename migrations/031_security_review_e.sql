-- Security review of Addendum E (M1, L5, L6).
--
-- M1: unsubscribe and newsletter preference links are signed with a random
-- secret per address, so they can be revoked (a new secret when a subscriber
-- is deleted or signs up again). Keyed by a keyed hash of the address, so an
-- erased subscriber's address is not kept here. legacy_ok: links signed
-- before this table existed still unsubscribe until the secret is replaced.
CREATE TABLE email_token_secrets (
  email_hash CHAR(64) NOT NULL PRIMARY KEY,
  secret CHAR(64) NOT NULL,
  legacy_ok TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- L5: a reader sign-in request waits here until its link is opened; the
-- reader account is created only then. Removed by the readers_cleanup cron.
CREATE TABLE reader_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  display_name VARCHAR(120) NOT NULL DEFAULT '',
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reader_requests_token (token_hash),
  KEY ix_reader_requests_email (email),
  KEY ix_reader_requests_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- L6: a pending or unsubscribed address that signs up again keeps its record
-- as it is; the new name, topics and consent wait here until confirmed.
ALTER TABLE subscribers ADD COLUMN pending_changes TEXT NULL AFTER unsubscribed_at;
