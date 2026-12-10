-- Addendum G security review (2026-12-10).
--
-- H1: an admin limited to chapters stays limited when those chapters go.
-- users.scoped marks a chapter admin; with no chapters left their scope is
-- empty (they reach nothing), never the whole site. Only a super admin on
-- Users and roles makes an admin unscoped again. A chapter that an admin is
-- limited to can no longer be deleted (RESTRICT instead of CASCADE).
ALTER TABLE users
  ADD COLUMN scoped TINYINT(1) NOT NULL DEFAULT 0 AFTER role;

UPDATE users u SET u.scoped = 1
 WHERE u.role = 'admin' AND EXISTS (SELECT 1 FROM admin_chapters ac WHERE ac.user_id = u.id);

ALTER TABLE admin_chapters
  DROP FOREIGN KEY fk_admin_chapters_chapter;

ALTER TABLE admin_chapters
  ADD CONSTRAINT fk_admin_chapters_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE RESTRICT;
