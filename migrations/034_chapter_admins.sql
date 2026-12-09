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

UPDATE campaigns c
   JOIN branches b ON b.id = CAST(JSON_UNQUOTE(JSON_EXTRACT(c.audience, '$.value')) AS UNSIGNED)
    SET c.chapter_id = b.id
 WHERE JSON_VALID(c.audience) AND JSON_UNQUOTE(JSON_EXTRACT(c.audience, '$.type')) = 'chapter';
