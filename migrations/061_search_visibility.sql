-- Addendum L: search engines and AI assistants.
-- L3: keep one item out of search engines.
ALTER TABLE pages ADD COLUMN noindex TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE posts ADD COLUMN noindex TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE events ADD COLUMN noindex TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE albums ADD COLUMN noindex TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE services ADD COLUMN noindex TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE portfolio_projects ADD COLUMN noindex TINYINT(1) NOT NULL DEFAULT 0;
-- L6: daily totals only. Nothing about the visitor.
CREATE TABLE IF NOT EXISTS search_visits (
  day DATE NOT NULL,
  kind VARCHAR(10) NOT NULL COMMENT 'visit = a person came from there, read = its crawler read the page',
  source VARCHAR(30) NOT NULL,
  path VARCHAR(190) NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (day, kind, source, path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
-- L7: what search engines were last told (IndexNow).
CREATE TABLE IF NOT EXISTS indexnow_sent (
  url_hash CHAR(64) NOT NULL PRIMARY KEY,
  path VARCHAR(700) NOT NULL,
  lastmod VARCHAR(19) NOT NULL DEFAULT '',
  sent_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
