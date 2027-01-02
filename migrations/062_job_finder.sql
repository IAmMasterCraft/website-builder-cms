-- Job finder: vacancies read from employers' own job lists, checked, then approved by a person.
CREATE TABLE job_sources (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL COMMENT 'the employer, or the service that lists the jobs',
  role ENUM('employer','service') NOT NULL DEFAULT 'employer',
  address VARCHAR(500) NOT NULL COMMENT 'the job list as pasted; its kind follows from it',
  employer_site VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'page on the employer''s own website that leads to the list',
  places VARCHAR(300) NOT NULL DEFAULT '' COMMENT 'comma-separated; empty = everywhere',
  confirmed_how ENUM('','link','person') NOT NULL DEFAULT '',
  confirmed_at DATETIME NULL,
  confirmed_by INT UNSIGNED NULL,
  permission_note VARCHAR(300) NOT NULL DEFAULT '' COMMENT 'who allowed us to use this list, and when',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_run_at DATETIME NULL,
  last_ok_at DATETIME NULL,
  last_error VARCHAR(300) NOT NULL DEFAULT '',
  last_found INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_job_sources_confirmed FOREIGN KEY (confirmed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE job_finds (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_id INT UNSIGNED NOT NULL,
  ref CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'sha1 of the source''s own id',
  same_key CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '' COMMENT 'sha1 of title, employer and place',
  url VARCHAR(500) NOT NULL DEFAULT '',
  apply_url VARCHAR(500) NOT NULL DEFAULT '',
  title VARCHAR(200) NOT NULL DEFAULT '',
  organisation VARCHAR(200) NOT NULL DEFAULT '',
  location VARCHAR(200) NOT NULL DEFAULT '',
  job_type ENUM('full_time','part_time','contract','volunteer','internship') NOT NULL DEFAULT 'full_time',
  is_remote TINYINT(1) NOT NULL DEFAULT 0,
  salary_text VARCHAR(120) NOT NULL DEFAULT '',
  posted_on DATE NULL,
  closing_date DATE NULL,
  checks TEXT NULL COMMENT 'JSON list of [ok|note|bad, text]',
  verdict ENUM('confirmed','unconfirmed','suspicious') NOT NULL DEFAULT 'unconfirmed',
  status ENUM('new','approved','dismissed','duplicate','gone','skipped') NOT NULL DEFAULT 'new',
  missed TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'successful readings in a row without it',
  job_id INT UNSIGNED NULL,
  read_at DATETIME NOT NULL COMMENT 'when the advert itself was last read',
  first_seen_at DATETIME NOT NULL,
  last_seen_at DATETIME NOT NULL,
  UNIQUE KEY uq_job_finds (source_id, ref),
  KEY ix_job_finds_list (status, verdict, first_seen_at),
  KEY ix_job_finds_same (same_key),
  CONSTRAINT fk_job_finds_source FOREIGN KEY (source_id) REFERENCES job_sources(id) ON DELETE CASCADE,
  CONSTRAINT fk_job_finds_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE jobs
  ADD COLUMN source_name VARCHAR(160) NOT NULL DEFAULT '' COMMENT 'job finder: where it was found' AFTER apply_email,
  ADD COLUMN confirmed_how ENUM('','employer','person') NOT NULL DEFAULT '' AFTER source_name,
  ADD COLUMN confirmed_at DATETIME NULL AFTER confirmed_how;
