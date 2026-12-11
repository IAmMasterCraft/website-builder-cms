-- Addendum H stage 3: certificates (H4).
--
-- One table for both kinds:
--  * membership: one per member (member_id UNIQUE), created the first time
--    the member (or an admin) opens it. Name, type, chapter and dates are
--    read from the member when it is shown; the row holds the number and the
--    verification code. Deleting the member (or the account) deletes it.
--  * inauguration: issued by an admin to a chapter. The chapter's name, the
--    level wording, the date and the signatories are kept as issued. A
--    reissue adds a new row and marks the old one replaced (replaced_by),
--    so /verify can say "replaced". If the chapter is deleted the row stays
--    (chapter_id NULL) and /verify says it is no longer valid.
CREATE TABLE certificates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('membership','inauguration') NOT NULL,
  number VARCHAR(40) NOT NULL,
  code VARCHAR(40) NOT NULL,
  member_id INT UNSIGNED NULL,
  chapter_id INT UNSIGNED NULL,
  chapter_name VARCHAR(160) NOT NULL DEFAULT '',
  level VARCHAR(80) NOT NULL DEFAULT '',
  issued_on DATE NOT NULL,
  signatories TEXT NULL COMMENT 'JSON list of {name,title,media_id}',
  status ENUM('current','replaced') NOT NULL DEFAULT 'current',
  replaced_by INT UNSIGNED NULL,
  replaced_at DATETIME NULL,
  issued_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_certificates_number (number),
  UNIQUE KEY uq_certificates_member (member_id),
  KEY ix_certificates_chapter (kind, chapter_id, status),
  CONSTRAINT fk_certificates_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
  CONSTRAINT fk_certificates_chapter FOREIGN KEY (chapter_id) REFERENCES branches(id) ON DELETE SET NULL,
  CONSTRAINT fk_certificates_replaced FOREIGN KEY (replaced_by) REFERENCES certificates(id) ON DELETE SET NULL,
  CONSTRAINT fk_certificates_issuer FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
