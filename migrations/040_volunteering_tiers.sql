-- Addendum H stage 1: volunteering (H1), change of membership type (H5) and
-- the Officer flag (DH1).

-- A shared history of status changes and notes for the H workflows
-- (volunteer applications and type change requests now; proposals, reports
-- and expense claims later). owner_user_id is the account the record is
-- about, so the history goes when that account is deleted.
CREATE TABLE record_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  record_type VARCHAR(40) NOT NULL,
  record_id INT UNSIGNED NOT NULL,
  owner_user_id INT UNSIGNED NULL,
  status_from VARCHAR(30) NULL,
  status_to VARCHAR(30) NOT NULL,
  note VARCHAR(1000) NOT NULL DEFAULT '',
  actor_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_record_history_record (record_type, record_id, id),
  CONSTRAINT fk_record_history_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_record_history_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- H1: the areas members can volunteer in (one list for the whole site).
CREATE TABLE volunteer_areas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(1000) NOT NULL DEFAULT '',
  is_open TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_volunteer_areas_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- H1: one application per member and area. Its chapter is the member's
-- chapter (members.chapter_id), so it follows the member when they move.
-- An area with applications cannot be deleted (close it instead).
CREATE TABLE volunteer_applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  area_id INT UNSIGNED NOT NULL,
  skills VARCHAR(2000) NOT NULL DEFAULT '',
  availability VARCHAR(2000) NOT NULL DEFAULT '',
  status ENUM('pending','approved','declined','withdrawn') NOT NULL DEFAULT 'pending',
  admin_note VARCHAR(1000) NOT NULL DEFAULT '',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_volunteer_apps_member (member_id, area_id, status),
  KEY ix_volunteer_apps_status (status, created_at),
  KEY ix_volunteer_apps_area (area_id, status),
  CONSTRAINT fk_volunteer_apps_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
  CONSTRAINT fk_volunteer_apps_area FOREIGN KEY (area_id) REFERENCES volunteer_areas(id) ON DELETE RESTRICT,
  CONSTRAINT fk_volunteer_apps_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- H5: a member asks to move to another membership type; an admin decides.
-- The chapter is the member's chapter, as for volunteering.
CREATE TABLE tier_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id INT UNSIGNED NOT NULL,
  from_type VARCHAR(60) NOT NULL DEFAULT '',
  to_type VARCHAR(60) NOT NULL,
  reason VARCHAR(1000) NOT NULL DEFAULT '',
  status ENUM('pending','approved','declined','withdrawn') NOT NULL DEFAULT 'pending',
  admin_note VARCHAR(1000) NOT NULL DEFAULT '',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_tier_requests_member (member_id, status),
  KEY ix_tier_requests_status (status, created_at),
  CONSTRAINT fk_tier_requests_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
  CONSTRAINT fk_tier_requests_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- DH1: members an admin marked as Officer (reports, expense claims and the
-- Officers audience use it in later stages).
ALTER TABLE members
  ADD COLUMN officer TINYINT(1) NOT NULL DEFAULT 0,
  ADD KEY ix_members_officer (officer);
