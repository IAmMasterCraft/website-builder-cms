-- Addendum K5: what the media library lacked.
ALTER TABLE media
  ADD COLUMN caption VARCHAR(300) NOT NULL DEFAULT '' AFTER alt,
  ADD COLUMN permission_note VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'private: who allowed its use, and where that is written' AFTER caption;
