-- Addendum K2: businesses and products. Visitors only ever get approved_url; website_url is what an editor typed.
CREATE TABLE listings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  summary VARCHAR(600) NULL,
  category VARCHAR(80) NOT NULL DEFAULT '',
  logo_media_id INT UNSIGNED NULL,
  cover_media_id INT UNSIGNED NULL,
  image_alt VARCHAR(300) NOT NULL DEFAULT '',
  readiness VARCHAR(20) NOT NULL DEFAULT '',
  website_url VARCHAR(500) NULL COMMENT 'as typed; never shown to visitors',
  approved_url VARCHAR(500) NULL COMMENT 'the address visitors get',
  approved_at DATETIME NULL,
  approved_by INT UNSIGNED NULL,
  button_label VARCHAR(60) NOT NULL DEFAULT '',
  without_url ENUM('enquiry','none') NOT NULL DEFAULT 'enquiry',
  owner_id INT UNSIGNED NULL COMMENT 'who answers enquiries about it',
  status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_listings_slug (slug),
  KEY ix_listings_list (status, sort),
  CONSTRAINT fk_listings_logo FOREIGN KEY (logo_media_id) REFERENCES media(id) ON DELETE SET NULL,
  CONSTRAINT fk_listings_cover FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE SET NULL,
  CONSTRAINT fk_listings_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_listings_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE contact_messages
  ADD CONSTRAINT fk_contact_messages_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE SET NULL;
