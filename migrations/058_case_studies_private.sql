-- Addendum K3: what visitors must never see has a table of its own, so that no public query on portfolio_projects can bring it along.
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
