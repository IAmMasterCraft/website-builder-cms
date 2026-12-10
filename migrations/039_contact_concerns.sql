-- Confidential concerns (safeguarding, whistleblowing) sent with a contact section set to "concerns".
-- Only super admins see them in the inbox; the sender may leave their name and email out.
ALTER TABLE contact_messages
  ADD COLUMN kind ENUM('message','concern') NOT NULL DEFAULT 'message' AFTER id,
  ADD KEY ix_contact_kind (kind);
