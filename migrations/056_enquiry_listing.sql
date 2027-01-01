-- Addendum K2: an enquiry outlives the record it was about.
ALTER TABLE contact_messages
  ADD CONSTRAINT fk_contact_messages_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE SET NULL;
