-- Addendum E3: creators and publishers. A portfolio of projects with
-- disciplines and a gallery, publishing (authors with profiles and bylines,
-- series, magazine issues), newsletter subscribers who are not members
-- (DE2: email only, double opt-in, topics), a podcast with shows and
-- episodes (DE3: audio uploaded to the media library or an external URL),
-- and reader accounts so readers can comment without a membership.

-- ---- Portfolio ---------------------------------------------------------------

CREATE TABLE portfolio_disciplines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(100) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_portfolio_disciplines_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE portfolio_projects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  client VARCHAR(160) NULL,
  year SMALLINT UNSIGNED NULL,
  role VARCHAR(160) NULL,
  summary VARCHAR(600) NULL,
  body MEDIUMTEXT NULL COMMENT 'the case study',
  cover_media_id INT UNSIGNED NULL,
  external_url VARCHAR(500) NULL,
  featured TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('draft','published') NOT NULL DEFAULT 'published',
  sort INT NOT NULL DEFAULT 0,
  seo_title VARCHAR(200) NULL,
  seo_description VARCHAR(300) NULL,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_portfolio_projects_slug (slug),
  KEY ix_portfolio_projects_list (status, featured, sort),
  FULLTEXT KEY ft_portfolio (title, summary, body),
  CONSTRAINT fk_portfolio_cover FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE portfolio_project_disciplines (
  project_id INT UNSIGNED NOT NULL,
  discipline_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (project_id, discipline_id),
  KEY ix_ppd_discipline (discipline_id),
  CONSTRAINT fk_ppd_project FOREIGN KEY (project_id) REFERENCES portfolio_projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_ppd_discipline FOREIGN KEY (discipline_id) REFERENCES portfolio_disciplines(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The gallery of a project: images from the media library and video embeds
-- (YouTube or Vimeo links, shown through the same allow-list as the Embed section).
CREATE TABLE portfolio_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  kind ENUM('image','video') NOT NULL,
  media_id INT UNSIGNED NULL,
  video_url VARCHAR(500) NOT NULL DEFAULT '',
  caption VARCHAR(300) NOT NULL DEFAULT '',
  alt VARCHAR(300) NOT NULL DEFAULT '',
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_portfolio_items_project (project_id, sort),
  CONSTRAINT fk_portfolio_items_project FOREIGN KEY (project_id) REFERENCES portfolio_projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_portfolio_items_media FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- Publishing --------------------------------------------------------------

-- Author profiles. An author may be linked to a staff account: posts that
-- account writes get the author's byline by default.
CREATE TABLE authors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  role_title VARCHAR(160) NULL,
  bio MEDIUMTEXT NULL,
  photo_media_id INT UNSIGNED NULL,
  social TEXT NULL COMMENT 'JSON network => URL',
  user_id INT UNSIGNED NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'published',
  sort INT NOT NULL DEFAULT 0,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_authors_slug (slug),
  KEY ix_authors_user (user_id),
  CONSTRAINT fk_authors_photo FOREIGN KEY (photo_media_id) REFERENCES media(id) ON DELETE SET NULL,
  CONSTRAINT fk_authors_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bylines: a post can have several authors, in order.
CREATE TABLE post_authors (
  post_id INT UNSIGNED NOT NULL,
  author_id INT UNSIGNED NOT NULL,
  sort SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (post_id, author_id),
  KEY ix_post_authors_author (author_id),
  CONSTRAINT fk_post_authors_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_post_authors_author FOREIGN KEY (author_id) REFERENCES authors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE series (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  description TEXT NULL,
  cover_media_id INT UNSIGNED NULL,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_series_slug (slug),
  CONSTRAINT fk_series_cover FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Magazine issues. Their contents are the posts placed in them, in order.
CREATE TABLE issues (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  issue_date DATE NULL,
  cover_media_id INT UNSIGNED NULL,
  editor_note MEDIUMTEXT NULL,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_issues_slug (slug),
  UNIQUE KEY uq_issues_number (number),
  CONSTRAINT fk_issues_cover FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE posts
  ADD COLUMN series_id INT UNSIGNED NULL AFTER category_id,
  ADD COLUMN series_order SMALLINT UNSIGNED NULL AFTER series_id,
  ADD COLUMN issue_id INT UNSIGNED NULL AFTER series_order,
  ADD COLUMN issue_order SMALLINT UNSIGNED NULL AFTER issue_id,
  ADD KEY ix_posts_series (series_id, series_order),
  ADD KEY ix_posts_issue (issue_id, issue_order),
  ADD CONSTRAINT fk_posts_series FOREIGN KEY (series_id) REFERENCES series(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_posts_issue FOREIGN KEY (issue_id) REFERENCES issues(id) ON DELETE SET NULL;

-- ---- Newsletter subscribers (DE2) -------------------------------------------

CREATE TABLE newsletter_topics (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(100) NOT NULL,
  description VARCHAR(300) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'ticked on the sign-up form',
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_newsletter_topics_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- An address that asked for the newsletter. pending: waiting for the
-- confirmation click (double opt-in); active: receives campaigns sent to
-- subscribers; unsubscribed: left (kept as a record; also suppressed).
CREATE TABLE subscribers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  first_name VARCHAR(80) NOT NULL DEFAULT '',
  status ENUM('pending','active','unsubscribed') NOT NULL DEFAULT 'pending',
  source VARCHAR(120) NOT NULL DEFAULT '' COMMENT 'the page or form it came from',
  confirm_hash CHAR(64) NULL,
  confirm_sent_at DATETIME NULL,
  confirmed_at DATETIME NULL,
  consent_ip VARCHAR(45) NOT NULL DEFAULT '',
  unsubscribed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_subscribers_email (email),
  UNIQUE KEY uq_subscribers_confirm (confirm_hash),
  KEY ix_subscribers_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subscriber_topics (
  subscriber_id INT UNSIGNED NOT NULL,
  topic_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (subscriber_id, topic_id),
  KEY ix_subscriber_topics_topic (topic_id),
  CONSTRAINT fk_st_subscriber FOREIGN KEY (subscriber_id) REFERENCES subscribers(id) ON DELETE CASCADE,
  CONSTRAINT fk_st_topic FOREIGN KEY (topic_id) REFERENCES newsletter_topics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- Podcast (DE3) -----------------------------------------------------------

CREATE TABLE podcast_shows (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  summary VARCHAR(600) NULL,
  description MEDIUMTEXT NULL,
  author_name VARCHAR(160) NOT NULL DEFAULT '',
  owner_email VARCHAR(190) NULL,
  cover_media_id INT UNSIGNED NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Society & Culture',
  language VARCHAR(12) NOT NULL DEFAULT 'en',
  explicit TINYINT(1) NOT NULL DEFAULT 0,
  show_type ENUM('episodic','serial') NOT NULL DEFAULT 'episodic',
  status ENUM('draft','published') NOT NULL DEFAULT 'published',
  sort INT NOT NULL DEFAULT 0,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_podcast_shows_slug (slug),
  CONSTRAINT fk_podcast_shows_cover FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- guid is set once when the episode is created and never changes, so podcast
-- apps do not show an edited episode twice.
CREATE TABLE podcast_episodes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  show_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  guid VARCHAR(100) NOT NULL,
  season SMALLINT UNSIGNED NULL,
  episode_number SMALLINT UNSIGNED NULL,
  episode_type ENUM('full','trailer','bonus') NOT NULL DEFAULT 'full',
  summary VARCHAR(600) NULL,
  show_notes MEDIUMTEXT NULL,
  transcript MEDIUMTEXT NULL,
  audio_media_id INT UNSIGNED NULL,
  audio_url VARCHAR(500) NULL,
  audio_length BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'bytes, for the feed enclosure',
  audio_type VARCHAR(40) NOT NULL DEFAULT 'audio/mpeg',
  duration_seconds INT UNSIGNED NULL,
  explicit TINYINT(1) NOT NULL DEFAULT 0,
  cover_media_id INT UNSIGNED NULL,
  status ENUM('draft','published','scheduled') NOT NULL DEFAULT 'draft',
  publish_at DATETIME NULL,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_podcast_episodes_slug (slug),
  UNIQUE KEY uq_podcast_episodes_guid (guid),
  KEY ix_podcast_episodes_show (show_id, status, publish_at),
  FULLTEXT KEY ft_podcast_episodes (title, summary, show_notes),
  CONSTRAINT fk_episodes_show FOREIGN KEY (show_id) REFERENCES podcast_shows(id),
  CONSTRAINT fk_episodes_audio FOREIGN KEY (audio_media_id) REFERENCES media(id) ON DELETE SET NULL,
  CONSTRAINT fk_episodes_cover FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- Reader accounts ---------------------------------------------------------

-- A reader signs in with a link sent by email (no password, no membership)
-- and can comment and like. Readers never see members-only content.
ALTER TABLE users MODIFY role ENUM('super_admin','admin','member','group','reader') NOT NULL DEFAULT 'member';
