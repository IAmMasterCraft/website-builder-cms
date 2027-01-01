-- Addendum I: two-step login (I1), redirects (I2), off-site backups (I3).
CREATE TABLE two_step (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  secret VARCHAR(255) NOT NULL COMMENT 'sealed (secret_seal)',
  last_step BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'time step of the last code used: a code works once',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_two_step_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE two_step_recovery (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  KEY ix_two_step_recovery (user_id, code_hash),
  CONSTRAINT fk_two_step_recovery_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE redirects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  from_path VARCHAR(400) NOT NULL,
  from_hash CHAR(64) NOT NULL COMMENT 'sha256 of from_path: exact match, whatever the collation',
  to_path VARCHAR(500) NOT NULL,
  code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
  is_auto TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'made by Gather when an address changed',
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  last_hit_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_redirects_from (from_hash),
  CONSTRAINT fk_redirects_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE offsite_copies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL COMMENT 'the backup file this is a copy of',
  object_key VARCHAR(400) NOT NULL,
  target CHAR(64) NOT NULL COMMENT 'hash of endpoint and bucket: copies elsewhere are left alone',
  size BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sent_at DATETIME NULL,
  tries INT UNSIGNED NOT NULL DEFAULT 0,
  error VARCHAR(300) NOT NULL DEFAULT '',
  next_try_at DATETIME NULL,
  UNIQUE KEY uq_offsite_copies (target, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
