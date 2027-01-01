-- Addendum K3: case study details of a portfolio project, all of them public. The private ones are in the next file.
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
