-- Addendum E2: businesses and services. Services with prices, opening hours
-- per location with exceptions, booking and enquiry requests (DE1: requests
-- the business confirms by email, not real-time slots), testimonials as
-- content, and the services each team member offers. Prices are integers in
-- minor units of the one site currency (D2.1).

CREATE TABLE services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  summary VARCHAR(600) NULL,
  body MEDIUMTEXT NULL,
  category VARCHAR(80) NULL,
  cover_media_id INT UNSIGNED NULL,
  -- fixed: "£45"; from: "From £45"; range: "£45 to £90"; request: "Price on request"; none: no price shown.
  price_type ENUM('none','fixed','from','range','request') NOT NULL DEFAULT 'none',
  price_minor BIGINT NULL,
  price_max_minor BIGINT NULL,
  duration_minutes SMALLINT UNSIGNED NULL,
  bookable TINYINT(1) NOT NULL DEFAULT 1,
  featured TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('draft','published') NOT NULL DEFAULT 'published',
  sort INT NOT NULL DEFAULT 0,
  seo_title VARCHAR(200) NULL,
  seo_description VARCHAR(300) NULL,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_services_slug (slug),
  KEY ix_services_list (status, sort, name),
  FULLTEXT KEY ft_services (name, summary, body),
  CONSTRAINT fk_services_cover FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The services each team member (leader) offers.
CREATE TABLE leader_services (
  leader_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (leader_id, service_id),
  KEY ix_leader_services_service (service_id),
  CONSTRAINT fk_leader_services_leader FOREIGN KEY (leader_id) REFERENCES leaders(id) ON DELETE CASCADE,
  CONSTRAINT fk_leader_services_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Places the business opens. Times are wall-clock times in the site time zone.
CREATE TABLE business_locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  address VARCHAR(300) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  map_url VARCHAR(500) NOT NULL DEFAULT '',
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Weekly hours: up to two opening periods per weekday (ISO 1 = Monday ... 7 = Sunday).
-- A period that closes at or before it opens runs past midnight.
CREATE TABLE opening_hours (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  location_id INT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL,
  opens TIME NOT NULL,
  closes TIME NOT NULL,
  KEY ix_opening_hours_location (location_id, weekday, opens),
  CONSTRAINT fk_opening_hours_location FOREIGN KEY (location_id) REFERENCES business_locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Holidays and special hours: closed, or open opens-closes, on every day from start_date to end_date.
CREATE TABLE hours_exceptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  location_id INT UNSIGNED NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  label VARCHAR(120) NOT NULL DEFAULT '',
  closed TINYINT(1) NOT NULL DEFAULT 1,
  opens TIME NULL,
  closes TIME NULL,
  KEY ix_hours_exceptions_dates (location_id, start_date, end_date),
  CONSTRAINT fk_hours_exceptions_location FOREIGN KEY (location_id) REFERENCES business_locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Booking and enquiry requests. Customers need no account. preferred holds up
-- to three wishes as JSON [{date, time}] (time: a HH:MM or "" for any time).
-- confirmed_start is UTC. Personal data is removed by the retention job.
CREATE TABLE bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(16) NOT NULL,
  kind ENUM('booking','enquiry') NOT NULL DEFAULT 'booking',
  service_id INT UNSIGNED NULL,
  service_name VARCHAR(200) NOT NULL DEFAULT '',
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  preferred TEXT NULL,
  message TEXT NULL,
  consent_at DATETIME NOT NULL,
  status ENUM('new','replied','confirmed','declined','completed') NOT NULL DEFAULT 'new',
  confirmed_start DATETIME NULL,
  confirmed_minutes SMALLINT UNSIGNED NULL,
  notes TEXT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  replied_at DATETIME NULL,
  closed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bookings_ref (ref),
  KEY ix_bookings_status (status, created_at),
  KEY ix_bookings_closed (closed_at),
  CONSTRAINT fk_bookings_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Emails sent from the bookings inbox, and status changes (the request's history).
CREATE TABLE booking_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  event_type ENUM('received','reply','confirmed','declined','completed','reopened','note') NOT NULL,
  subject VARCHAR(250) NOT NULL DEFAULT '',
  body TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_booking_events_booking (booking_id, id),
  CONSTRAINT fk_booking_events_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Batched admin emails about new requests (as D2): the last request each admin was told about.
CREATE TABLE booking_admin_notices (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  last_booking_id INT UNSIGNED NOT NULL DEFAULT 0,
  last_sent_at DATETIME NULL,
  CONSTRAINT fk_booking_admin_notices_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users ADD COLUMN booking_emails TINYINT(1) NOT NULL DEFAULT 1 AFTER payment_emails;

-- Testimonials as content. Only entries with the permission tick are shown;
-- sample entries (demo content) are never shown to visitors.
CREATE TABLE testimonials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quote TEXT NOT NULL,
  name VARCHAR(120) NOT NULL,
  role VARCHAR(120) NOT NULL DEFAULT '',
  company VARCHAR(120) NOT NULL DEFAULT '',
  photo_media_id INT UNSIGNED NULL,
  source VARCHAR(200) NOT NULL DEFAULT '',
  given_on DATE NULL,
  rating TINYINT UNSIGNED NULL,
  permission TINYINT(1) NOT NULL DEFAULT 0,
  is_sample TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('draft','published') NOT NULL DEFAULT 'published',
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_testimonials_list (status, sort),
  CONSTRAINT fk_testimonials_photo FOREIGN KEY (photo_media_id) REFERENCES media(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('bookings.retention_months', '24');

-- Attachments of queued emails (the booking confirmation's .ics), JSON
-- [{name, type, data (base64)}]; small text attachments only.
ALTER TABLE email_queue ADD COLUMN attachments MEDIUMTEXT NULL AFTER headers;
