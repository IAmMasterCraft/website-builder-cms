-- Addendum H stage 2: project proposals (H2), reports (H3) and the private
-- attachments both use (and expense claims will use, H6).

-- Review of stage 1: a history entry is either for the record's owner (a
-- note or a status change they may see) or internal to the reviewers.
-- Existing entries (volunteering, type requests) were all shown to members.
ALTER TABLE record_history
  ADD COLUMN owner_visible TINYINT(1) NOT NULL DEFAULT 1 AFTER note;

-- Private files attached to a workflow record. The file is a private media
-- row (folder "attachments") that is never served by its media URL; it is
-- downloaded only through /attachments/{token} after the record's access
-- check. The record's own code deletes rows and files with the record.
CREATE TABLE record_attachments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  record_type VARCHAR(40) NOT NULL,
  record_id INT UNSIGNED NOT NULL,
  media_id INT UNSIGNED NOT NULL,
  token CHAR(32) NOT NULL,
  original_name VARCHAR(255) NOT NULL DEFAULT '',
  mime VARCHAR(100) NOT NULL DEFAULT '',
  size INT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_record_attachments_token (token),
  KEY ix_record_attachments_record (record_type, record_id),
  CONSTRAINT fk_record_attachments_media FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE CASCADE,
  CONSTRAINT fk_record_attachments_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- H2: a project proposal from a member or a group account. Its chapter is
-- set when it is sent: the member's chapter, or for a group the chapter
-- that matches the place chosen in the form (none = unscoped admins only).
-- The rough cost is in that chapter's currency, kept with the row.
CREATE TABLE proposals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  chapter_id INT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  problem TEXT NOT NULL,
  country_code CHAR(2) NULL,
  country_name VARCHAR(80) NULL,
  admin1_code VARCHAR(20) NULL,
  admin1_name VARCHAR(120) NULL,
  admin2_code VARCHAR(30) NULL,
  admin2_name VARCHAR(120) NULL,
  locality VARCHAR(80) NULL,
  people_affected VARCHAR(300) NOT NULL DEFAULT '',
  outcomes TEXT NOT NULL,
  cost_minor BIGINT NULL,
  currency CHAR(3) NOT NULL,
  status ENUM('submitted','under_review','more_info','approved','declined') NOT NULL DEFAULT 'submitted',
  admin_note VARCHAR(1000) NOT NULL DEFAULT '',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  project_post_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_proposals_user (user_id, created_at),
  KEY ix_proposals_status (status, created_at),
  KEY ix_proposals_chapter (chapter_id, status),
  CONSTRAINT fk_proposals_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_proposals_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL,
  CONSTRAINT fk_proposals_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_proposals_post FOREIGN KEY (project_post_id) REFERENCES posts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- H3: the kinds of report (one list for the site).
CREATE TABLE report_types (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_report_types_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO report_types (name, sort) VALUES
  ('Minutes of a meeting', 10), ('Activity report', 20), ('Project report', 30), ('Financial report', 40);

-- H3: a report from an admin or an Officer. user_id is kept NULL when a
-- staff account is deleted (the report is the organisation's record);
-- an Officer's reports go with their member account (account_delete()).
CREATE TABLE reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  author_name VARCHAR(160) NOT NULL DEFAULT '',
  type_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  chapter_id INT UNSIGNED NULL,
  activity_date DATE NOT NULL,
  body MEDIUMTEXT NOT NULL,
  proposal_id INT UNSIGNED NULL,
  project_post_id INT UNSIGNED NULL,
  status ENUM('submitted','acknowledged','returned') NOT NULL DEFAULT 'submitted',
  admin_note VARCHAR(1000) NOT NULL DEFAULT '',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_reports_user (user_id, created_at),
  KEY ix_reports_status (status, activity_date),
  KEY ix_reports_chapter (chapter_id, status),
  KEY ix_reports_type (type_id),
  CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_reports_type FOREIGN KEY (type_id) REFERENCES report_types(id) ON DELETE RESTRICT,
  CONSTRAINT fk_reports_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL,
  CONSTRAINT fk_reports_proposal FOREIGN KEY (proposal_id) REFERENCES proposals(id) ON DELETE SET NULL,
  CONSTRAINT fk_reports_post FOREIGN KEY (project_post_id) REFERENCES posts(id) ON DELETE SET NULL,
  CONSTRAINT fk_reports_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
