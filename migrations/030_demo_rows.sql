-- Addendum E5: demo content is recorded as it is loaded, so "Remove all demo
-- content" deletes exactly the rows (and media files) the demo created and
-- puts back the settings it changed, and the admin can label demo rows as
-- samples. Rows the owner adds later are never recorded here.

CREATE TABLE demo_rows (
  table_name VARCHAR(64) NOT NULL,
  -- the row id for tables with an id column, otherwise the primary key
  -- values as a JSON array
  row_key VARCHAR(255) NOT NULL,
  kind VARCHAR(16) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (table_name, row_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE demo_settings (
  setting_key VARCHAR(120) NOT NULL PRIMARY KEY,
  had_before TINYINT(1) NOT NULL DEFAULT 0,
  before_value MEDIUMTEXT NULL,
  demo_value MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
