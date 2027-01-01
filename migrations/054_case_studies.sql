-- Addendum K3: case study details of a portfolio project. What visitors must never see is in a table of its own,
-- so that no public query on portfolio_projects can bring it along.
ALTER TABLE portfolio_projects
  ADD COLUMN case_type VARCHAR(20) NOT NULL DEFAULT '',
  ADD COLUMN sector VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN location VARCHAR(160) NOT NULL DEFAULT '',
  ADD COLUMN delivered VARCHAR(80) NOT NULL DEFAULT '' COMMENT 'as words: March 2026, 2024 to 2025',
  ADD COLUMN challenge TEXT NULL,
  ADD COLUMN scope TEXT NULL,
  ADD COLUMN intervention TEXT NULL,
  ADD COLUMN outcome TEXT NULL,
  ADD COLUMN measurement_period VARCHAR(160) NOT NULL DEFAULT '',
  ADD COLUMN baseline VARCHAR(300) NOT NULL DEFAULT '',
  ADD COLUMN author_name VARCHAR(160) NOT NULL DEFAULT '',
  ADD COLUMN related_name VARCHAR(160) NOT NULL DEFAULT '',
  ADD COLUMN related_label VARCHAR(60) NOT NULL DEFAULT '',
  ADD COLUMN related_url VARCHAR(500) NOT NULL DEFAULT '';

CREATE TABLE portfolio_private (
  project_id INT UNSIGNED NOT NULL PRIMARY KEY,
  evidence VARCHAR(1000) NOT NULL DEFAULT '',
  permission_status ENUM('not_asked','asked','given','anonymised','refused') NOT NULL DEFAULT 'not_asked',
  approver VARCHAR(160) NOT NULL DEFAULT '',
  reviewed_on DATE NULL,
  image_consent VARCHAR(500) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_portfolio_private_project FOREIGN KEY (project_id) REFERENCES portfolio_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- K5: what the media library lacked.
ALTER TABLE media
  ADD COLUMN caption VARCHAR(300) NOT NULL DEFAULT '' AFTER alt,
  ADD COLUMN permission_note VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'private: who allowed its use, and where that is written' AFTER caption;
