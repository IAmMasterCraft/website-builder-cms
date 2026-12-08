-- Addendum E1: site kinds and switchable features. Installs made before
-- Addendum E become a "Charity or association" site with every feature it had
-- switched on. New installs pick their kind in the installer, which replaces
-- these two rows. INSERT IGNORE keeps a value that is already stored.
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('site.kind', '"charity"'),
  ('features', '{"membership":true,"payments":true,"birthdays":true,"messages":true,"jobs":true,"radio":true,"events":true,"gallery":true,"downloads":true,"team":true,"awards":true,"branches":true,"donations":true,"campaigns":true,"comments":true,"services":false,"bookings":false,"portfolio":false,"publishing":false,"podcast":false}');
