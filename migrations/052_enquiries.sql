-- Addendum K1: the inbox becomes an enquiry pipeline where the feature is on. Every new column has a default,
-- so messages stay as they are and a site that leaves the feature off sees no difference.
ALTER TABLE contact_messages
  ADD COLUMN organisation VARCHAR(190) NOT NULL DEFAULT '' AFTER phone,
  ADD COLUMN topic VARCHAR(160) NOT NULL DEFAULT '' COMMENT 'the answer to the form''s first dropdown' AFTER organisation,
  ADD COLUMN listing_id INT UNSIGNED NULL COMMENT 'the business or product it is about' AFTER topic,
  ADD COLUMN listing_name VARCHAR(160) NOT NULL DEFAULT '' COMMENT 'its name on that day' AFTER listing_id,
  ADD COLUMN page_title VARCHAR(200) NOT NULL DEFAULT '' COMMENT 'the page''s title on that day' AFTER page_id,
  ADD COLUMN stage ENUM('new','in_review','contacted','qualified','closed') NOT NULL DEFAULT 'new',
  ADD COLUMN owner_id INT UNSIGNED NULL,
  ADD COLUMN follow_up_on DATE NULL COMMENT 'in the site time zone',
  ADD COLUMN reminded_on DATE NULL COMMENT 'the follow-up date a reminder went out for',
  ADD COLUMN last_activity_at DATETIME NULL COMMENT 'empty: when it came, or was replied to',
  ADD COLUMN dedupe_hash CHAR(64) NULL,
  ADD KEY ix_contact_stage (stage, created_at),
  ADD KEY ix_contact_follow_up (follow_up_on),
  ADD KEY ix_contact_dedupe (dedupe_hash, created_at),
  ADD KEY ix_contact_listing (listing_id),
  ADD CONSTRAINT fk_contact_messages_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL;
