-- Site agent, stage 3: admin work.

-- The number behind "Person 12". What is sent to the AI company names people
-- only by it. `mark` is a keyed hash of the email address, not the address.
CREATE TABLE agent_people (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mark CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  UNIQUE KEY uq_agent_people (mark)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Regular tasks: they read and prepare for the administrator they belong to.
CREATE TABLE agent_schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  ask VARCHAR(2000) NOT NULL,
  rule ENUM('daily','weekdays','weekly','monthly') NOT NULL,
  day TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'weekly: 1 (Monday) to 7; monthly: 1 to 28',
  at_time CHAR(5) NOT NULL COMMENT 'HH:MM in the site time zone',
  active TINYINT(1) NOT NULL DEFAULT 1,
  next_at DATETIME NOT NULL,
  last_at DATETIME NULL,
  note VARCHAR(300) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_agent_schedules_due (active, next_at),
  KEY ix_agent_schedules_user (user_id),
  CONSTRAINT fk_agent_schedules_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE agent_tasks ADD schedule_id INT UNSIGNED NULL AFTER kind,
  ADD CONSTRAINT fk_agent_tasks_schedule FOREIGN KEY (schedule_id) REFERENCES agent_schedules(id) ON DELETE SET NULL;
