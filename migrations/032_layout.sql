-- Addendum F: layout variety. Sites installed before Addendum F keep the layout
-- they had (edge-aligned header, index-column footer, every hero and section on
-- its own Layout setting, the theme's own motion) until the owner applies a
-- theme's layout or changes a style on the Design screen. New installs replace
-- this row when the installer applies the chosen theme with its layout.
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('layout', '{"header":"edge","footer":"columns","hero":"classic","motion":"classic","sections":"classic","density":"classic"}');
