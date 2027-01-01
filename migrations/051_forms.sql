-- Addendum J1: forms built in the admin area, and the answers sent with them.
CREATE TABLE forms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  intro TEXT NOT NULL,
  fields MEDIUMTEXT NOT NULL COMMENT 'JSON list of questions: id, type, label, hint, required, options',
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  closes_on DATE NULL COMMENT 'last day it takes answers, in the site time zone',
  closed_message VARCHAR(300) NOT NULL DEFAULT '',
  access ENUM('public','members') NOT NULL DEFAULT 'public',
  submit_label VARCHAR(40) NOT NULL DEFAULT '',
  success_message VARCHAR(500) NOT NULL DEFAULT '',
  privacy_note VARCHAR(500) NOT NULL DEFAULT '',
  notify_email VARCHAR(190) NOT NULL DEFAULT '' COMMENT 'empty: the contact address',
  notify TINYINT(1) NOT NULL DEFAULT 1,
  retention_months SMALLINT UNSIGNED NOT NULL DEFAULT 24 COMMENT '0: kept until deleted by hand',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_forms_slug (slug),
  CONSTRAINT fk_forms_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- An entry keeps the wording of each question as it was when it was answered.
-- Files are record_attachments of type form_entry.
CREATE TABLE form_entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  form_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL COMMENT 'the member who was logged in',
  answers MEDIUMTEXT NOT NULL COMMENT 'JSON list: id, type, label, value (media for a file)',
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_form_entries_form (form_id, created_at),
  KEY ix_form_entries_unread (read_at),
  KEY ix_form_entries_user (user_id),
  CONSTRAINT fk_form_entries_form FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
  CONSTRAINT fk_form_entries_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
