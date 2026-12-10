-- Addendum G stage 2: chapter admins (G5).
--
-- An admin account (role admin, never a super admin) can be limited to one
-- or more chapters. Its scope is the chosen chapters and every chapter below
-- them. An admin with no rows here is unscoped and works as before.
CREATE TABLE admin_chapters (
  user_id INT UNSIGNED NOT NULL,
  chapter_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, chapter_id),
  KEY ix_admin_chapters_chapter (chapter_id),
  CONSTRAINT fk_admin_chapters_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_admin_chapters_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit entries written by a scoped admin record the chapter (the item's
-- chapter when the action has one, otherwise the admin's chapters), as text
-- so the entry stays readable after a chapter is renamed or removed.
ALTER TABLE audit_log
  ADD COLUMN chapter VARCHAR(255) NULL AFTER summary;

-- A campaign's chapter: set when its audience is "members of a chapter", so
-- chapter admins see and send only their chapters' campaigns.
ALTER TABLE campaigns
  ADD COLUMN chapter_id INT UNSIGNED NULL AFTER audience,
  ADD KEY ix_campaigns_chapter (chapter_id),
  ADD CONSTRAINT fk_campaigns_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;

-- (Security review 2026-12-10: the type check and a digits-only guard sit
-- inside the join, so no other audience value is ever cast to a number:
-- strict MySQL 8 refuses "Truncated incorrect INTEGER value". Same result.)
UPDATE campaigns c
   JOIN branches b ON b.id = CAST(IF(JSON_VALID(c.audience),
          IF(JSON_UNQUOTE(JSON_EXTRACT(c.audience, '$.type')) = 'chapter' AND JSON_UNQUOTE(JSON_EXTRACT(c.audience, '$.value')) REGEXP '^[0-9]+$',
             JSON_UNQUOTE(JSON_EXTRACT(c.audience, '$.value')), NULL),
          NULL) AS UNSIGNED)
    SET c.chapter_id = b.id;
