-- Site agent, stage 1 (spec: website-builder-re/specs/site-agent.md).
-- Runs of the agent, every change it made (with what it takes to undo it),
-- the facts it took from the client's brief, and what the client still owes.
CREATE TABLE agent_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  kind VARCHAR(20) NOT NULL,
  provider VARCHAR(40) NOT NULL DEFAULT '',
  model VARCHAR(120) NOT NULL DEFAULT '',
  task TEXT NULL,
  status ENUM('running','done','stopped','failed') NOT NULL DEFAULT 'running',
  note VARCHAR(500) NOT NULL DEFAULT '',
  steps INT UNSIGNED NOT NULL DEFAULT 0,
  input_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
  cached_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
  cache_write_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
  output_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
  cost_microusd BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME NULL,
  CONSTRAINT fk_agent_runs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE agent_changes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  tool VARCHAR(60) NOT NULL,
  kind VARCHAR(30) NOT NULL,
  item_type VARCHAR(40) NOT NULL,
  item_id INT UNSIGNED NULL,
  summary VARCHAR(250) NOT NULL,
  before_json MEDIUMTEXT NULL,
  after_json MEDIUMTEXT NULL,
  undone_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_agent_changes_item (item_type, item_id),
  CONSTRAINT fk_agent_changes_run FOREIGN KEY (run_id) REFERENCES agent_runs(id) ON DELETE SET NULL,
  CONSTRAINT fk_agent_changes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE agent_facts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  value TEXT NOT NULL,
  source_file VARCHAR(255) NOT NULL,
  quote TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_agent_facts_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE agent_placeholders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(160) NOT NULL,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_agent_placeholders_label (label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
