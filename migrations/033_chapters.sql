-- Addendum G stage 1: chapters (G1-G4).
--
-- Branches become chapters (one concept, DG1): the `branches` table keeps
-- its name and rows (feature key `branches`), and gains a level, a parent,
-- a place from the location lists (ISO country, GeoNames first/second-level
-- codes and their names, as member_locations), a coordinator (a leader; the
-- typed name stays in contact_person), the coordinator's desk (rich text and
-- an optional photo). Existing branches keep their slug and become local
-- chapters with no place set; /branches redirects to /chapters.
ALTER TABLE branches
  ADD COLUMN level ENUM('national','state','local') NOT NULL DEFAULT 'local' AFTER slug,
  ADD COLUMN parent_id INT UNSIGNED NULL AFTER level,
  ADD COLUMN country_code CHAR(2) NULL AFTER region,
  ADD COLUMN country_name VARCHAR(80) NULL AFTER country_code,
  ADD COLUMN admin1_code VARCHAR(20) NULL AFTER country_name,
  ADD COLUMN admin1_name VARCHAR(120) NULL AFTER admin1_code,
  ADD COLUMN admin2_code VARCHAR(30) NULL AFTER admin1_name,
  ADD COLUMN admin2_name VARCHAR(120) NULL AFTER admin2_code,
  ADD COLUMN coordinator_leader_id INT UNSIGNED NULL AFTER contact_person,
  ADD COLUMN desk_body MEDIUMTEXT NULL AFTER description,
  ADD COLUMN desk_photo_media_id INT UNSIGNED NULL AFTER desk_body,
  ADD KEY ix_branches_parent (parent_id),
  ADD KEY ix_branches_place (country_code, admin1_code, admin2_code),
  ADD CONSTRAINT fk_branches_parent FOREIGN KEY (parent_id) REFERENCES branches(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_branches_coordinator FOREIGN KEY (coordinator_leader_id) REFERENCES leaders(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_branches_desk_photo FOREIGN KEY (desk_photo_media_id) REFERENCES media(id) ON DELETE SET NULL;

-- G3: optional chapter on content (no chapter = global, as before). Leaders
-- get one too, so a chapter page can list its own leaders.
ALTER TABLE posts
  ADD COLUMN chapter_id INT UNSIGNED NULL,
  ADD KEY ix_posts_chapter (chapter_id),
  ADD CONSTRAINT fk_posts_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;
ALTER TABLE events
  ADD COLUMN chapter_id INT UNSIGNED NULL,
  ADD KEY ix_events_chapter (chapter_id),
  ADD CONSTRAINT fk_events_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;
ALTER TABLE albums
  ADD COLUMN chapter_id INT UNSIGNED NULL,
  ADD KEY ix_albums_chapter (chapter_id),
  ADD CONSTRAINT fk_albums_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;
ALTER TABLE downloads
  ADD COLUMN chapter_id INT UNSIGNED NULL,
  ADD KEY ix_downloads_chapter (chapter_id),
  ADD CONSTRAINT fk_downloads_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;
ALTER TABLE leaders
  ADD COLUMN chapter_id INT UNSIGNED NULL,
  ADD KEY ix_leaders_chapter (chapter_id),
  ADD CONSTRAINT fk_leaders_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;

-- G4: a member's chapter. Worked out from where they live (chapter_override = 0)
-- or set by an admin (chapter_override = 1, kept by recalculation).
ALTER TABLE members
  ADD COLUMN chapter_id INT UNSIGNED NULL,
  ADD COLUMN chapter_override TINYINT(1) NOT NULL DEFAULT 0,
  ADD KEY ix_members_chapter (chapter_id),
  ADD CONSTRAINT fk_members_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;

-- G2: messages sent from a chapter page's contact form name their chapter.
ALTER TABLE contact_messages
  ADD COLUMN chapter_id INT UNSIGNED NULL,
  ADD CONSTRAINT fk_contact_messages_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL;

-- G4: dues can apply to the members of a chapter (and its local chapters).
ALTER TABLE payment_items
  MODIFY applies_to ENUM('everyone','membership_type','location','members','nobody','chapter') NOT NULL DEFAULT 'everyone';
