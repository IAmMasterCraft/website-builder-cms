-- Chapters: a postal address, and which contact details the public page shows.
-- Existing chapters keep showing what they showed; the new address is hidden by default.
ALTER TABLE branches
  ADD COLUMN address VARCHAR(300) NULL AFTER meeting_venue,
  ADD COLUMN show_coordinator TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN show_email TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN show_phone TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN show_meeting TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN show_address TINYINT(1) NOT NULL DEFAULT 0;
