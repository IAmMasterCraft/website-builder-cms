-- Addendum K1: each admin chooses for themselves.
ALTER TABLE users
  ADD COLUMN enquiry_emails TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'an email about every new enquiry they may read';
