-- Files a person attached to a message to the assistant: media ids, "12,13".
-- The files themselves are ordinary items of the media library.
ALTER TABLE agent_messages ADD files VARCHAR(200) NOT NULL DEFAULT '' AFTER body;
