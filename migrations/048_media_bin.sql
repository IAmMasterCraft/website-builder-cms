-- The bin of the media library. A file in the bin has no row in `media`, so
-- nothing can list, use or serve it. `data` is that row, to put it back under
-- the same number; the file itself waits in storage/bin.
CREATE TABLE media_bin (
  media_id INT UNSIGNED NOT NULL PRIMARY KEY,
  path VARCHAR(255) NOT NULL,
  data MEDIUMTEXT NOT NULL COMMENT 'JSON: the media row',
  binned_by INT UNSIGNED NULL,
  binned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_media_bin_path (path),
  KEY ix_media_bin_at (binned_at),
  CONSTRAINT fk_media_bin_user FOREIGN KEY (binned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
