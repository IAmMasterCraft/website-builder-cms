-- Site agent, stage 2: conversations in the admin area, and changes that wait
-- for a person's approval (rules T6 and T7, section 6 of the spec).

-- One conversation with one model. `state` is the model's own history
-- (compressed JSON in that company's format); `progress` is what was under way
-- when a step began, so an interrupted step is never silently repeated.
CREATE TABLE agent_tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  kind VARCHAR(20) NOT NULL,
  title VARCHAR(160) NOT NULL,
  provider VARCHAR(40) NOT NULL,
  model VARCHAR(120) NOT NULL,
  base VARCHAR(300) NOT NULL DEFAULT '',
  effort VARCHAR(10) NOT NULL DEFAULT 'medium',
  status ENUM('queued','working','ready','stopped','failed') NOT NULL DEFAULT 'queued',
  run_id INT UNSIGNED NULL,
  state LONGBLOB NULL,
  progress MEDIUMTEXT NULL,
  stop_requested TINYINT(1) NOT NULL DEFAULT 0,
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  round TINYINT UNSIGNED NOT NULL DEFAULT 0,
  budget_microusd BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_agent_tasks_user (user_id, id),
  KEY ix_agent_tasks_status (status, id),
  CONSTRAINT fk_agent_tasks_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_agent_tasks_run FOREIGN KEY (run_id) REFERENCES agent_runs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What the person reads: their words, the agent's, and one line per step.
CREATE TABLE agent_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  task_id INT UNSIGNED NOT NULL,
  role ENUM('person','agent','step','note') NOT NULL,
  body MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_agent_messages_task (task_id, id),
  CONSTRAINT fk_agent_messages_task FOREIGN KEY (task_id) REFERENCES agent_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A change to a live site that a person has to approve. before/after come from
-- a rehearsal of the tool; approving runs the same tool with the same input.
CREATE TABLE agent_proposals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  task_id INT UNSIGNED NULL,
  run_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  tool VARCHAR(60) NOT NULL,
  input_json MEDIUMTEXT NOT NULL,
  kind VARCHAR(30) NOT NULL,
  item_type VARCHAR(40) NOT NULL,
  item_id INT UNSIGNED NULL,
  summary VARCHAR(250) NOT NULL,
  before_json MEDIUMTEXT NULL,
  after_json MEDIUMTEXT NULL,
  status ENUM('waiting','approved','rejected','replaced','outdated') NOT NULL DEFAULT 'waiting',
  note VARCHAR(500) NOT NULL DEFAULT '',
  told TINYINT(1) NOT NULL DEFAULT 0,
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  change_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_agent_proposals_status (status, id),
  KEY ix_agent_proposals_task (task_id, id),
  CONSTRAINT fk_agent_proposals_task FOREIGN KEY (task_id) REFERENCES agent_tasks(id) ON DELETE SET NULL,
  CONSTRAINT fk_agent_proposals_run FOREIGN KEY (run_id) REFERENCES agent_runs(id) ON DELETE SET NULL,
  CONSTRAINT fk_agent_proposals_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_agent_proposals_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_agent_proposals_change FOREIGN KEY (change_id) REFERENCES agent_changes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE agent_runs ADD task_id INT UNSIGNED NULL AFTER id, ADD KEY ix_agent_runs_task (task_id),
  ADD CONSTRAINT fk_agent_runs_task FOREIGN KEY (task_id) REFERENCES agent_tasks(id) ON DELETE SET NULL;
