-- Addendum H stage 5: partner tools for group accounts (H7).
-- H8 (email audiences) needs no new tables: it reads chapters, admin_chapters,
-- volunteer_applications and members.officer.

-- H7: products and services a group offers. An admin approves each one
-- before it shows (on the group's public page and in the members' "Partner
-- offers" list); editing an approved item sends it back for approval. The
-- image is an ordinary public media item (folder "partners").
CREATE TABLE partner_offers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  description VARCHAR(2000) NOT NULL DEFAULT '',
  link VARCHAR(500) NOT NULL DEFAULT '',
  image_media_id INT UNSIGNED NULL,
  status ENUM('pending','approved','declined') NOT NULL DEFAULT 'pending',
  admin_note VARCHAR(1000) NOT NULL DEFAULT '',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_partner_offers_group (group_id, status),
  KEY ix_partner_offers_status (status, created_at),
  CONSTRAINT fk_partner_offers_group FOREIGN KEY (group_id) REFERENCES groups_orgs(id) ON DELETE CASCADE,
  CONSTRAINT fk_partner_offers_image FOREIGN KEY (image_media_id) REFERENCES media(id) ON DELETE SET NULL,
  CONSTRAINT fk_partner_offers_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- H7 "Work with a partner" (DH2): a group posts an opening; members express
-- interest with a short message. Nothing else is collected.
CREATE TABLE partner_openings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  description VARCHAR(4000) NOT NULL DEFAULT '',
  closes_on DATE NOT NULL,
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_partner_openings_group (group_id, status),
  KEY ix_partner_openings_open (status, closes_on),
  CONSTRAINT fk_partner_openings_group FOREIGN KEY (group_id) REFERENCES groups_orgs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One expression of interest per member and opening; withdrawing deletes it.
CREATE TABLE partner_interests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  opening_id INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  message VARCHAR(1000) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_partner_interests (opening_id, member_id),
  KEY ix_partner_interests_member (member_id),
  CONSTRAINT fk_partner_interests_opening FOREIGN KEY (opening_id) REFERENCES partner_openings(id) ON DELETE CASCADE,
  CONSTRAINT fk_partner_interests_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- H7 programmes: site-wide (not chapter-scoped), with the groups taking part.
CREATE TABLE programmes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(160) NOT NULL,
  description VARCHAR(4000) NOT NULL DEFAULT '',
  published TINYINT(1) NOT NULL DEFAULT 0,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_programmes_slug (slug),
  UNIQUE KEY uq_programmes_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE programme_groups (
  programme_id INT UNSIGNED NOT NULL,
  group_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (programme_id, group_id),
  KEY ix_programme_groups_group (group_id),
  CONSTRAINT fk_programme_groups_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE,
  CONSTRAINT fk_programme_groups_group FOREIGN KEY (group_id) REFERENCES groups_orgs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- H7 referrals (DH3): each group gets a random share code for
-- /join/group?ref=...; a group that registers through it records who sent it.
ALTER TABLE groups_orgs
  ADD COLUMN ref_code CHAR(12) NULL,
  ADD COLUMN referred_by_group_id INT UNSIGNED NULL,
  ADD UNIQUE KEY uq_groups_ref_code (ref_code),
  ADD KEY ix_groups_referred_by (referred_by_group_id),
  ADD CONSTRAINT fk_groups_referred_by FOREIGN KEY (referred_by_group_id) REFERENCES groups_orgs(id) ON DELETE SET NULL;
