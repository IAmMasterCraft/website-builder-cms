-- Your own artwork for certificates: names printed on an inauguration certificate.
ALTER TABLE certificates
  ADD COLUMN people TEXT NULL COMMENT 'JSON list of up to 3 names to print, for example the coordinators' AFTER signatories;
